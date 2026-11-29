# Android share-to-Sinora

Sinora uses the Web Share Target API for the first Android share workflow. It
keeps the client JavaScript-based while allowing an installed Sinora PWA to
appear in the Pixel 6 share sheet.

## Install and test

1. Open `https://app.sinora.local` in Chrome on the Pixel 6.
2. Use Chrome's **Add to Home screen** or **Install app** action.
3. Sign in to Sinora in the installed app.
4. Open a page in Chrome, choose **Share**, and select **Sinora**.
5. Sinora saves the shared URL through the authenticated capture endpoint.

The share payload accepts a URL, title, or URL contained in shared text. If the
user is not signed in when sharing, the URL remains in the share URL until
sign-in completes and the capture can be submitted.
