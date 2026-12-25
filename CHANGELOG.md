# Changelog

## Unreleased

- Add a queued backfill command for pending article extraction.

- Add a mark-all-as-read action for active feeds.

- Add reader-journey and native offline-store smoke coverage.

- Add tested FIFO offline share capture queueing with duplicate URL suppression.
- Add regression coverage for offline article-state recovery after reconnecting.
- Add feeds from the reader with optional existing or new tag assignment and queued initial refresh.
- Add reversible feed unsubscribe that preserves articles, history, and offline content.
- Add inline tag rename and safe tag deletion without deleting associated feeds.
- Validate captured URLs, including offline sync mutations, against the outbound request safety policy.
- Refresh the reader visual system with Tailwind colour tokens, a consistent light reading canvas, warm yellow highlights, clearer active navigation, and stronger keyboard focus states.
- Add user-selected automatic offline downloads for feeds and tags.
- Resolve offline article state mutations with client-timestamp last-write-wins handling.
- Synchronise queued article state and pulled server state after reconnecting.
- Add an HTTPS-only Android WebView shell and debug APK build instructions.
- Add authenticated OPML export with feed tags and source URLs.
- Add bounded feed refresh retries and clearer XML/parser error messages.
- Add production deployment, backup, restore, and recovery guidance.

## [0.1.1](https://github.com/smededwards/sinora/compare/v0.1.0...v0.1.1) (2026-12-25)


### Features

* **android:** add native offline article store ([642fe0a](https://github.com/smededwards/sinora/commit/642fe0a4f7ddfb577f58e39f80dec8a3ebbed56d))
* **android:** add native offline article store ([a47bde8](https://github.com/smededwards/sinora/commit/a47bde890e6bd2137577025d3b9b7cb38e432d18))
* **android:** add sideloadable reader shell ([fb8b4ee](https://github.com/smededwards/sinora/commit/fb8b4ee23a4d5f1fb85a25afe4ba24aa4ec0e669))
* **android:** add sideloadable reader shell ([bda93b0](https://github.com/smededwards/sinora/commit/bda93b0b1834edc0fa1abca24c6cfcfd8239951e))
* **android:** add Sinora launcher icon ([50e8046](https://github.com/smededwards/sinora/commit/50e8046261c5b8c4a8d8cddf928bd8f490bc25ce))
* **android:** add Sinora launcher icon ([1f70c10](https://github.com/smededwards/sinora/commit/1f70c10bd1c3250c3446f5e44b12ae78e3e1ab02))
* **app:** build Sinora reading MVP ([677b88d](https://github.com/smededwards/sinora/commit/677b88d03a5a299bc13437fd17b804940e4c50a3))
* **capture:** add Android share target ([496b02e](https://github.com/smededwards/sinora/commit/496b02ee51eafcd0fcd340bcb1ee30fe4475e3ae))
* **capture:** add Android share target ([6d28171](https://github.com/smededwards/sinora/commit/6d28171ad76968a3e768085fef7d7514764b2ec5))
* **capture:** add browser save extension ([5e45985](https://github.com/smededwards/sinora/commit/5e459852924f7e544b16363ee4ef61710221d04b))
* **capture:** add browser save extension ([6e4082c](https://github.com/smededwards/sinora/commit/6e4082cde9a68b4582f1545594cd669805876bdf))
* **capture:** queue offline saves ([27975b5](https://github.com/smededwards/sinora/commit/27975b50491b800ce4379e8de1f8a1f9f7b15bce))
* **capture:** queue offline saves ([fb9b4ba](https://github.com/smededwards/sinora/commit/fb9b4ba011cca9270d46f4a98557fabb8a146481))
* **extraction:** backfill pending article content ([7404edd](https://github.com/smededwards/sinora/commit/7404edd9b666f50fbe162741b973079a3c1ca49d))
* **extraction:** backfill pending article content ([5e4636f](https://github.com/smededwards/sinora/commit/5e4636fc0888d28bd288c9f5d7ba6edc315fd1bf))
* **feeds:** add feeds from the reader ([146b6b5](https://github.com/smededwards/sinora/commit/146b6b5df4cf7dfa09531dbe7ef9fc6884c5f196))
* **feeds:** add feeds from the reader ([42997e9](https://github.com/smededwards/sinora/commit/42997e9c8310d6c8614b31382a232a9e5f1baba2))
* **feeds:** add health and retry controls ([2a840fe](https://github.com/smededwards/sinora/commit/2a840fe6e8d36aa1544b49b12c84410cf3989909))
* **feeds:** add health and retry controls ([3fd5f6e](https://github.com/smededwards/sinora/commit/3fd5f6eae0c4f72dbb0e249cd169fc719da2c5eb))
* **feeds:** add refresh history and recovery visibility ([eb6a3a0](https://github.com/smededwards/sinora/commit/eb6a3a05e461da041fc31c62f9dc55274b82a615))
* **feeds:** add refresh history and recovery visibility ([e4b248c](https://github.com/smededwards/sinora/commit/e4b248c0e90a8c6831ddf0056bf88769028d3722))
* **feeds:** add reversible unsubscribe ([f82ce53](https://github.com/smededwards/sinora/commit/f82ce53f4d1ab37df44e86a82bae09626a54ea55))
* **feeds:** add reversible unsubscribe ([9697da6](https://github.com/smededwards/sinora/commit/9697da6f0ae479c6219221c997b51b4af52a7d5d))
* **feeds:** create tags while adding feeds ([98f8a81](https://github.com/smededwards/sinora/commit/98f8a8127bbe0b32fb198a46c3c95c330f6bf0b0))
* **feeds:** create tags while adding feeds ([8075b69](https://github.com/smededwards/sinora/commit/8075b6921a1e675e98380bd3027cf337556d7119))
* **feeds:** queue feed refresh jobs ([f861ad3](https://github.com/smededwards/sinora/commit/f861ad31ad5428fafc829d5155a0883736d11807))
* **feeds:** queue feed refresh jobs ([a4a0fb6](https://github.com/smededwards/sinora/commit/a4a0fb6e5d2ec71c43881381940d26208bf02996))
* **feeds:** retry failed refreshes ([c3c4e58](https://github.com/smededwards/sinora/commit/c3c4e5844fca1e74d40200bfbff4c763072fe2a6))
* **feeds:** retry failed refreshes ([bca9cc5](https://github.com/smededwards/sinora/commit/bca9cc51ae920698e61e4ac0903d2f4a2159dd80))
* **offline:** add automatic feed downloads ([3a368a8](https://github.com/smededwards/sinora/commit/3a368a8b2c9840b1890f877533b6a9c177f1645e))
* **offline:** add automatic feed downloads ([fd3c74b](https://github.com/smededwards/sinora/commit/fd3c74bbcce5ada7fdf17d06686994710731b35d))
* **offline:** add storage controls ([e72b5f3](https://github.com/smededwards/sinora/commit/e72b5f3453a75d929fa81db0c7dea3e5a9855da3))
* **offline:** add storage controls ([6744a24](https://github.com/smededwards/sinora/commit/6744a24fa57d6eab18bbeefc7d19a2d9d303b502))
* **offline:** cache shell and batch downloads ([eea7860](https://github.com/smededwards/sinora/commit/eea78606e6c2b426b341454c7ad4c68c95fa6353))
* **offline:** cache shell and batch downloads ([96e6886](https://github.com/smededwards/sinora/commit/96e688625b5b4f7e8b83711a71f27d30f404c0d2))
* **offline:** download feeds and tags ([9f7fca5](https://github.com/smededwards/sinora/commit/9f7fca5f84d232dc8eaed6ee40e6d64436d0bfcc))
* **offline:** download feeds and tags ([60f313a](https://github.com/smededwards/sinora/commit/60f313a621fd2ea261751dbd34efeadd8b8cc851))
* **offline:** remove downloaded articles ([e1d07df](https://github.com/smededwards/sinora/commit/e1d07dfb4a512ff10146604953be068132875be4))
* **offline:** remove downloaded articles ([f673e64](https://github.com/smededwards/sinora/commit/f673e64a3ced555180b982a9d1d1efe4b8fc723a))
* **offline:** store downloaded articles locally ([f19d8e0](https://github.com/smededwards/sinora/commit/f19d8e08e122ebc789113cfe016a944d978de6a9))
* **offline:** store downloaded articles locally ([36ff1c5](https://github.com/smededwards/sinora/commit/36ff1c5f081c2a827fd2cfe54167208d08e41dd3))
* **opml:** export configured feeds ([5d1241a](https://github.com/smededwards/sinora/commit/5d1241afdb9e6f236cb23b2c2f89b6cf0fbf2466))
* **opml:** export configured feeds ([3c398fc](https://github.com/smededwards/sinora/commit/3c398fcbeaedfd60e63dcccc1fbd9e2fa65f2226))
* **reader:** add article detail and reading filters ([e60668c](https://github.com/smededwards/sinora/commit/e60668c5ba9c6b4ca8a966403dc998c3b7343693))
* **reader:** add article detail and reading filters ([833cee1](https://github.com/smededwards/sinora/commit/833cee1ed3cc494588a7778c1786aa2087a67c64))
* **reader:** add article navigation controls ([b417ed4](https://github.com/smededwards/sinora/commit/b417ed41eb21b1935c9d43a49fdd3c25ab9fbf5e))
* **reader:** add article navigation controls ([4202d9e](https://github.com/smededwards/sinora/commit/4202d9e94f0765651bce28bf3b31fe884db550db))
* **reader:** add article search ([e304401](https://github.com/smededwards/sinora/commit/e304401cbb827902983f70026b5eeb454d6a613a))
* **reader:** add article search ([9036444](https://github.com/smededwards/sinora/commit/903644466f1a7e79d6618cf5c573579127c58bc9))
* **reader:** add bulk article actions ([8de8d6a](https://github.com/smededwards/sinora/commit/8de8d6a8f3c8407781b7f5b28b6dadd854d40368))
* **reader:** add bulk article actions ([024a7b9](https://github.com/smededwards/sinora/commit/024a7b96bf8902887b2f482beffca794aaec122c))
* **reader:** add extraction retry controls ([e453f72](https://github.com/smededwards/sinora/commit/e453f72efb3926793d78fd85d196601214f4c7a4))
* **reader:** add extraction retry controls ([3fdf29c](https://github.com/smededwards/sinora/commit/3fdf29c7f71d9e1e17428a3cef13f0d3d14d04b4))
* **reader:** add feed and tag navigation ([07ffc19](https://github.com/smededwards/sinora/commit/07ffc1967be35d799b8bdb1835f4b537e94c3697))
* **reader:** add feed and tag navigation ([047dc7c](https://github.com/smededwards/sinora/commit/047dc7c498fc87c0f520da9e446f19817ab08709))
* **reader:** add keyboard shortcuts ([2144866](https://github.com/smededwards/sinora/commit/21448662ecf2074a39c4b2297d55d3ebf36204fb))
* **reader:** add keyboard shortcuts ([019d549](https://github.com/smededwards/sinora/commit/019d549b31f4ba2afdfcd7b1927e2f1edea731b0))
* **reader:** add queue layout preferences ([5b5355b](https://github.com/smededwards/sinora/commit/5b5355bec98a0748f914bdea4c66ad8de669a82c))
* **reader:** add queue layout preferences ([e4f4644](https://github.com/smededwards/sinora/commit/e4f4644a293da21a97bfa67397dac419e9035a76))
* **reader:** extract canonical article content ([d6afb3a](https://github.com/smededwards/sinora/commit/d6afb3a1948e689c8a48e4bb23c9cc4fed1952f1))
* **reader:** extract canonical article content ([937e9d1](https://github.com/smededwards/sinora/commit/937e9d1fcffebd920bb2b32ee884b28dd494b0e0))
* **reader:** improve article cards ([41a7373](https://github.com/smededwards/sinora/commit/41a7373295c3837d70162a8ef738fdd793d9cb6d))
* **reader:** improve article cards ([94031fe](https://github.com/smededwards/sinora/commit/94031fee816ff7b836c25ca1459d19b0db10eb04))
* **reader:** mark active articles as read ([cbd509c](https://github.com/smededwards/sinora/commit/cbd509c07390c621fc59336426fad468a141b92a))
* **reader:** mark active articles as read ([bb69c96](https://github.com/smededwards/sinora/commit/bb69c96e2d89737a3ae049ac56dc42271ab733c9))
* **reader:** refine navigation and reading workflow ([8487cce](https://github.com/smededwards/sinora/commit/8487ccea6c381267cd357add52973efb312a9485))
* **reader:** refine navigation and reading workflow ([395782c](https://github.com/smededwards/sinora/commit/395782ca7777b4d529f342901a27a6f88553956e))
* **sync:** add idempotent mutation contract ([2189509](https://github.com/smededwards/sinora/commit/2189509134e073fbacfc9634c3718c5ebd9d5c8a))
* **sync:** add idempotent mutation contract ([6548b78](https://github.com/smededwards/sinora/commit/6548b78ff9b44d08669e773591af700a1560eb5d))
* **sync:** reconcile state after reconnect ([0f5a901](https://github.com/smededwards/sinora/commit/0f5a9014a5d2d6770a8f7440ddf1d8c299f56b28))
* **sync:** reconcile state after reconnect ([cda67b1](https://github.com/smededwards/sinora/commit/cda67b19c8b539cd1487cf3d9fc3a5437039f9d1))
* **sync:** resolve offline state conflicts ([a8f85ca](https://github.com/smededwards/sinora/commit/a8f85ca5e5bbc4f1b144a61ab627d51b6e86630c))
* **sync:** resolve offline state conflicts ([2f4f956](https://github.com/smededwards/sinora/commit/2f4f95624be05c325c6d0997f36f20ec02a3e14a))
* **tags:** manage feed tags ([a33ccc4](https://github.com/smededwards/sinora/commit/a33ccc47410cc7e767344d50f3b12e30e78d0167))
* **tags:** manage feed tags ([8c28bc4](https://github.com/smededwards/sinora/commit/8c28bc451c09efca900bd87bd46f842b800d52f2))
* **ui:** add persisted light and dark themes ([9479e94](https://github.com/smededwards/sinora/commit/9479e94181c282062ff479389a331d783313819e))
* **ui:** add yellow editorial reader theme ([067f6e6](https://github.com/smededwards/sinora/commit/067f6e696fee9d40c63ba5be254b0a9753665f09))
* **ui:** add yellow editorial reader theme ([fcc1c22](https://github.com/smededwards/sinora/commit/fcc1c22a4aa1367cfd407521af4a9f614bf583d4))
* **ui:** follow device colour preference ([fec0341](https://github.com/smededwards/sinora/commit/fec0341906bfb91c44683442345fc972183a6195))
* **ui:** refine responsive reader design ([b08cff3](https://github.com/smededwards/sinora/commit/b08cff3f4d314aec18471907960eac0657ac3933))
* **ui:** refine responsive reader design ([43c4e90](https://github.com/smededwards/sinora/commit/43c4e90d94991e5b1a2acf7381f77dc899521df5))


### Bug Fixes

* **a11y:** trap focus in reader navigation ([c5f36c6](https://github.com/smededwards/sinora/commit/c5f36c624fec911a55a0259d3641a23251309710))
* **a11y:** trap focus in reader navigation ([77203b2](https://github.com/smededwards/sinora/commit/77203b21747f9d5fb2bf154aa1de9a0d3875ae90))
* **android:** bypass ngrok browser warning ([b4f5815](https://github.com/smededwards/sinora/commit/b4f5815f952bd686389f96f23ab0e6bbb22ddaca))
* **android:** bypass ngrok browser warning ([3834b91](https://github.com/smededwards/sinora/commit/3834b915709e456f718f9d8b00cd431a234f5114))
* **android:** center the adaptive launcher icon ([6056d83](https://github.com/smededwards/sinora/commit/6056d8378ec328031ff302830b78906b7f0838c8))
* **android:** center the adaptive launcher icon ([2451925](https://github.com/smededwards/sinora/commit/24519257d611586d5b6af83e90b041aebf449b92))
* **android:** support USB local debug builds ([70b0a06](https://github.com/smededwards/sinora/commit/70b0a0698c770a695413e0660f90ed9dcef1d0b9))
* **android:** support USB local debug builds ([31b1bd6](https://github.com/smededwards/sinora/commit/31b1bd6b233347f97a1b47e3923099a901932c5e))
* **android:** support USB local development ([35c4dd7](https://github.com/smededwards/sinora/commit/35c4dd7710277ce2e06a0d6b8e011e1250213b3e))
* **android:** support USB local development ([3b2648d](https://github.com/smededwards/sinora/commit/3b2648dbc83fa7441e0cf90c791a2c97c8db4f7e))
* **android:** use adaptive yellow launcher icon ([60bec48](https://github.com/smededwards/sinora/commit/60bec4863ee8980c5883ebd25a11bafeeb5554e4))
* **android:** use legacy launcher icon assets ([1581135](https://github.com/smededwards/sinora/commit/15811356bf76a24ea06f2af9bdca98700cd6004a))
* **android:** use yellow adaptive icon background ([08a207a](https://github.com/smededwards/sinora/commit/08a207a7f86a92660e8c088f57708fc16add437c))
* **android:** validate room offline store support ([a51bd71](https://github.com/smededwards/sinora/commit/a51bd716f7992d8487e2101250e48cd130b94d93))
* **android:** validate Room offline store support ([c0c6d2c](https://github.com/smededwards/sinora/commit/c0c6d2cb5055dbb334a1df5251769d1d60481021))
* **api:** reject headerless guests cleanly ([09e9024](https://github.com/smededwards/sinora/commit/09e90245df494894f25a4e653b8caa234f406ac2))
* **build:** remove remote font fetch ([2e2f12a](https://github.com/smededwards/sinora/commit/2e2f12a2f7dc54360862eb3c2f8142721704a2c1))
* **capture:** guard empty queue errors ([1a075df](https://github.com/smededwards/sinora/commit/1a075dfed04acbbffbe0581cfdff83f5ffe14abe))
* **ci:** align release metadata with Sinora ([f2663b2](https://github.com/smededwards/sinora/commit/f2663b2da7945da6b92ac9c8107661d1a9ce2c69))
* **content:** improve feed parsing compatibility ([9d4e29a](https://github.com/smededwards/sinora/commit/9d4e29abe01c095cdbde39d81ddfbe0edc8b96a7))
* **content:** improve feed parsing compatibility ([22561eb](https://github.com/smededwards/sinora/commit/22561eb50a43eef891e866b416b221ec0f04f065))
* **feeds:** deduplicate articles by URL ([7a4a036](https://github.com/smededwards/sinora/commit/7a4a036d099483cfabccc70c476cec519397653c))
* **feeds:** deduplicate articles by URL ([b20efb7](https://github.com/smededwards/sinora/commit/b20efb752f9e514924fd30fc3a83f9bd04805c8b))
* **feeds:** prevent duplicate refresh work ([889a9c1](https://github.com/smededwards/sinora/commit/889a9c14af8656b82349cf496588128ab5e33c07))
* **feeds:** prevent duplicate refresh work ([7f519c5](https://github.com/smededwards/sinora/commit/7f519c549dc97f8f482ebd4fe7b23041ce5a68d6))
* **frontend:** prevent mobile reader overlap ([b721331](https://github.com/smededwards/sinora/commit/b721331377a95306ebb8fff28d3f561c2cfcbc58))
* **local:** isolate Sinora Docker volumes ([178e26d](https://github.com/smededwards/sinora/commit/178e26ded5b1266c6c0d8c8241363eb8488e00f8))
* **local:** isolate Sinora Docker volumes ([e822d11](https://github.com/smededwards/sinora/commit/e822d1119e7c08f0ef04e3ac005ab462c883b5e0))
* **offline:** preserve the cached reader shell ([d77f96e](https://github.com/smededwards/sinora/commit/d77f96ee11cd694706781781dbb0ebcfe2362b26))
* **offline:** preserve the cached reader shell ([56912ac](https://github.com/smededwards/sinora/commit/56912ac9eb3417cf8d4009f1423afb65d66f78d3))
* **reader:** refresh feeds before updating queue ([e4f3fd0](https://github.com/smededwards/sinora/commit/e4f3fd071f435ddbe4aa404eb1cfbd7094691006))
* **reader:** refresh feeds before updating queue ([20ee5b7](https://github.com/smededwards/sinora/commit/20ee5b7a1bae3069d41cfad34dfae31bf22e71da))
* **reader:** scroll to article heading ([8386451](https://github.com/smededwards/sinora/commit/8386451456643cf32342b9a2f0b408f00496201c))
* **reader:** scroll to article heading ([113f921](https://github.com/smededwards/sinora/commit/113f9212011a300f9b3e98f24c92bf6ab691e97a))
* **security:** harden content fetching and trusted origins ([37721e2](https://github.com/smededwards/sinora/commit/37721e2bfef295534e23a14efd97467ec4b1d0ba))
* **security:** harden content fetching and trusted origins ([779aee8](https://github.com/smededwards/sinora/commit/779aee84d2a7dcbab3e2906290b0f2d86fb8c20d))
* **security:** protect outbound requests and login ([b812e47](https://github.com/smededwards/sinora/commit/b812e477e8539e5a9230ebaaf8269db6583a2bb2))
* **security:** protect outbound requests and login ([5364546](https://github.com/smededwards/sinora/commit/5364546bc9e9cdd35e8c18d4e568c34bd48e6a9d))
* **security:** validate captured urls ([c752c3e](https://github.com/smededwards/sinora/commit/c752c3e9ad5b8a9a3147fecf1959ad6519e5b673))
* **security:** validate captured URLs ([3dfe41f](https://github.com/smededwards/sinora/commit/3dfe41fa3042b399c499041f73b9112fe1c17022))
* **sync:** stabilize cursors and prune mutations ([267e67f](https://github.com/smededwards/sinora/commit/267e67f7088469693c3e2a41a458982fc52af212))
* **sync:** stabilize cursors and prune mutations ([a1cdeb4](https://github.com/smededwards/sinora/commit/a1cdeb48ab185549bf7fc865aff68dff18043097))


### Performance Improvements

* **reader:** index article state filters ([e154449](https://github.com/smededwards/sinora/commit/e15444963a4e05b88136d34c73641c42ee42cc7c))
* **reader:** index article state filters ([4c2c07f](https://github.com/smededwards/sinora/commit/4c2c07f55885681990fb040aff1550de6f4d4bc7))

## [0.1.0] - Unreleased

### Added

- Create the standalone Laravel Sinora application.
- Mirror Effemeral’s CI, Docker, PHPStan, Pint, PHPUnit, and project-skill conventions.
- Add shared Traefik HTTPS routing for `app.sinora.local`.
- Add OPML import with folder-to-tag preservation and feed health tracking.
- Add RSS/Atom parsing with feed-provided article content and featured media.
- Add the initial Vue web Sinora shell with sign-in, feed refresh, capture, read/save state, and downloads.
- Queue feed ingestion through the Redis worker and report refreshes as queued work.
- Add feed health details and targeted retry controls for failed feeds.
- Add a Manifest V3 browser extension for saving the active page to Sinora.
- Add an installable PWA share target for saving URLs from Android browsers.
- Queue capture requests locally while the client is offline and sync them on reconnect.
- Store downloaded article content and featured images locally for offline reading.
- Add manual feed and tag downloads for offline reading.
- Add removal controls for downloaded articles.
- Add queued canonical article extraction with feed excerpt fallback.
- Add extraction status and manual retry controls for article pages.
- Add article search across feed metadata and readable content.
- Scroll the reader to the article heading when opening an article.
- Add authenticated pull/push sync endpoints with idempotent mutation IDs.
- Add the eight recommended feeds to the seed list.
- Add the Android offline API contract and local Docker volume isolation.
- Add native SQLite storage for downloaded articles in the Android shell.

### Known limitations

- Native Android packaging, browser extension capture, and full cross-client sync remain planned work.
