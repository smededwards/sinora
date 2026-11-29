# Sinora Save extension

This Manifest V3 extension saves the active browser tab to the authenticated
Sinora capture endpoint.

## Install locally

1. Open `chrome://extensions` or `edge://extensions`.
2. Enable Developer mode.
3. Choose **Load unpacked** and select this directory.
4. Open the extension's **Details** page and choose **Extension options**.
5. Enter the Sinora URL and a personal access token.
6. Open an article, select the extension, and choose **Save page**.

The default URL is `https://app.sinora.local`. The extension currently allows
that local Sinora host in its manifest; production host permissions will need a
separate release decision.
