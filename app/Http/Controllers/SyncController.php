<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\ArticleState;
use App\Models\Capture;
use App\Models\SyncMutation;
use App\Services\OutboundUrlPolicy;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class SyncController extends Controller
{
    /**
     * Create the synchronisation controller.
     *
     * @param  OutboundUrlPolicy  $urlPolicy  The server-side URL safety policy.
     */
    public function __construct(private OutboundUrlPolicy $urlPolicy) {}

    /**
     * Apply client mutations exactly once for the authenticated user.
     *
     * @param  Request  $request  The request containing client mutations.
     */
    public function push(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mutations' => ['required', 'array', 'max:100'],
            'mutations.*.id' => ['required', 'string', 'max:100'],
            'mutations.*.type' => ['required', 'in:article_state,capture'],
            'mutations.*.payload' => ['required', 'array'],
            'mutations.*.payload.article_id' => ['sometimes', 'integer'],
            'mutations.*.payload.is_read' => ['sometimes', 'boolean'],
            'mutations.*.payload.is_saved' => ['sometimes', 'boolean'],
            'mutations.*.payload.downloaded_at' => ['sometimes', 'nullable', 'date'],
            'mutations.*.payload.client_updated_at' => ['sometimes', 'date'],
            'mutations.*.payload.url' => ['sometimes', 'url'],
            'mutations.*.payload.title' => ['sometimes', 'nullable', 'string'],
        ]);
        $accepted = [];
        $ignored = [];

        foreach ($data['mutations'] as $mutation) {
            $applied = DB::transaction(function () use ($request, $mutation): bool {
                $record = SyncMutation::firstOrCreate(
                    ['user_id' => $request->user()->id, 'mutation_id' => $mutation['id']],
                    [
                        'type' => $mutation['type'],
                        'payload' => $mutation['payload'],
                        'applied_at' => now(),
                    ],
                );

                if (! $record->wasRecentlyCreated) {
                    return false;
                }

                $this->applyMutation($request, $mutation['type'], $mutation['payload']);

                return true;
            });

            if ($applied) {
                $accepted[] = $mutation['id'];
            } else {
                $ignored[] = $mutation['id'];
            }
        }

        return response()->json(['accepted' => $accepted, 'ignored' => $ignored]);
    }

    /**
     * Return state and captures changed after the supplied cursor.
     *
     * @param  Request  $request  The request containing an optional ISO cursor.
     */
    public function pull(Request $request): JsonResponse
    {
        $data = $request->validate(['cursor' => ['nullable', 'date']]);
        $cursor = isset($data['cursor']) ? Carbon::parse($data['cursor']) : null;
        $userId = $request->user()->id;
        $watermark = now();

        $states = ArticleState::query()
            ->where('user_id', $userId)
            ->when($cursor, fn ($query) => $query->where('updated_at', '>', $cursor))
            ->where('updated_at', '<=', $watermark)
            ->get(['article_id', 'is_read', 'is_saved', 'downloaded_at', 'client_updated_at', 'updated_at']);
        $captures = Capture::query()
            ->where('user_id', $userId)
            ->when($cursor, fn ($query) => $query->where('updated_at', '>', $cursor))
            ->where('updated_at', '<=', $watermark)
            ->get(['url', 'title', 'status', 'updated_at']);

        return response()->json([
            'cursor' => $watermark->toIso8601String(),
            'article_states' => $states,
            'captures' => $captures,
        ]);
    }

    /**
     * Apply one validated mutation to the user's canonical records.
     *
     * @param  Request  $request  The authenticated mutation request.
     * @param  string  $type  The mutation type.
     * @param  array<string, mixed>  $payload  The client mutation payload.
     *
     * @throws ValidationException When a mutation payload is incomplete.
     */
    private function applyMutation(Request $request, string $type, array $payload): void
    {
        if ($type === 'capture') {
            $this->applyCaptureMutation($request, $payload);

            return;
        }

        $articleId = $payload['article_id'] ?? null;
        if (! is_int($articleId) && ! is_numeric($articleId)) {
            throw ValidationException::withMessages(['mutations' => 'Article state mutations require an article_id.']);
        }
        Article::query()->findOrFail((int) $articleId);
        $state = [];
        foreach (['is_read', 'is_saved', 'downloaded_at'] as $key) {
            if (array_key_exists($key, $payload)) {
                $state[$key] = $payload[$key];
            }
        }

        if ($state === []) {
            throw ValidationException::withMessages(['mutations' => 'Article state mutations require a state value.']);
        }

        $clientUpdatedAt = isset($payload['client_updated_at'])
            ? Carbon::parse($payload['client_updated_at'])
            : now();
        $articleState = ArticleState::firstOrNew([
            'user_id' => $request->user()->id,
            'article_id' => (int) $articleId,
        ]);

        $existingClientUpdatedAt = $articleState->client_updated_at;
        if (
            $articleState->exists
            && $existingClientUpdatedAt !== null
            && Carbon::parse((string) $existingClientUpdatedAt)->greaterThanOrEqualTo($clientUpdatedAt)
        ) {
            return;
        }

        $articleState->fill($state + ['client_updated_at' => $clientUpdatedAt]);
        $articleState->save();
    }

    /**
     * Apply a capture mutation using the existing duplicate-safe capture rules.
     *
     * @param  Request  $request  The authenticated mutation request.
     * @param  array<string, mixed>  $payload  The capture mutation payload.
     *
     * @throws ValidationException When the capture URL is missing or invalid.
     */
    private function applyCaptureMutation(Request $request, array $payload): void
    {
        $url = $payload['url'] ?? null;
        if (! is_string($url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw ValidationException::withMessages(['mutations' => 'Capture mutations require a valid URL.']);
        }

        try {
            $this->urlPolicy->assertAllowed($url);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['mutations' => $exception->getMessage()]);
        }

        Capture::updateOrCreate(
            ['user_id' => $request->user()->id, 'url_hash' => hash('sha256', $url)],
            ['url' => $url, 'title' => is_string($payload['title'] ?? null) ? $payload['title'] : null, 'status' => 'queued'],
        );
    }
}
