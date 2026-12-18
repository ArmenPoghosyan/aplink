# aplink phone app

The phone version of the website at https://iot.aplink.am, without the
automation and scene builder. It is built with Expo (React Native, plain
JavaScript) and talks to this Laravel app's `routes/api.php`.

## Try it on your phone

1. Install **Expo Go** from the App Store or Google Play.
2. Start the app from this folder:

   ```bash
   cd resources/app
   npm install
   npx expo start
   ```

3. Scan the QR code it shows: on Android with Expo Go, on an iPhone with the
   Camera app. The phone and the computer must be on the same network (or run
   `npx expo start --tunnel`).

## Signing in

The app never sees the password. **Sign in** shows a code and opens the
website, where you sign in as usual and approve that code. The app then gets
its own token. **Sign out** on the More tab revokes the token on the server.

This is OAuth's device flow on the server's Passport. The app's client is made
by the migration `create_mobile_app_client`, and its id is in
`config/services.php` and `src/config.js`.

## Builds you can install

Builds are made in the cloud with EAS, so you don't need Android Studio or a
Mac. You need a free Expo account (`npx eas-cli@latest login`).

- Android APK to install directly: `npx eas-cli@latest build -p android --profile preview`
- Store builds: `npx eas-cli@latest build --profile production`

## Where things are

- `src/app/`: the screens (Expo Router: every file is a screen)
- `src/store/`: the data, in zustand stores filled by `/api/init`, as the
  website's Vuex stores are
- `src/live.js`: the server's pushes over Reverb
- `src/lib/`: device rules, icons and times, ported from the website
- `src/theme.js`: the colours, the same as the website's
