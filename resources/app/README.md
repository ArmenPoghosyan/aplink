# aplink app

The phone app (Expo / React Native, plain JavaScript) for the website at https://iot.aplink.am, without the automation and scene builder. It lives in `resources/app` of the server repository and talks to the server's `routes/api.php`. This file covers what a Windows PC needs to develop and build the **Android** app. iOS needs a Mac with Xcode or EAS Build and is not covered here.

Run every command below in this folder (`resources/app`).

## 1. Install

| What | Version | Where |
|---|---|---|
| Git | any recent | git-scm.com |
| Node.js (with npm) | 22.13 or later, or 24.3 or later (we use 24) | nodejs.org |
| JDK (Java) | **17** | Oracle JDK 17 or Eclipse Temurin 17. The JDK already contains the Java runtime (JRE); no separate JRE is needed. |
| Android Studio | latest | developer.android.com/studio. It's only needed for its SDK Manager; builds run from the terminal. |

Then open **Android Studio › More Actions › SDK Manager** (or **Settings › Languages & Frameworks › Android SDK**) and install the items below. On the **SDK Tools** tab, tick **Show Package Details** (bottom right) to pick exact versions.

| SDK Manager tab | Package | Version |
|---|---|---|
| SDK Platforms | Android SDK Platform | **37** (folder `platforms\android-37.0`) |
| SDK Tools | Android SDK Build-Tools | **36.0.0** and **37.0.0** |
| SDK Tools | NDK (Side by side) | **27.1.12297006** |
| SDK Tools | CMake | **3.31.6**. Not 3.22.1: its ninja fails on long Windows paths, so the build stops without 3.31.6 (see Troubleshooting). |
| SDK Tools | Android SDK Platform-Tools | latest (`adb`) |
| SDK Tools, optional | Android Emulator, plus an Android 37 system image | Needs the **Android Emulator hypervisor driver** (SDK Tools) or the Windows feature **Windows Hypervisor Platform**. |
| SDK Tools, optional | Google USB Driver | Only if `adb devices` doesn't list your phone. |

Gradle 9.4.1, the Android Gradle Plugin and Kotlin are downloaded by the build itself; don't install them.

## 2. Set the environment variables

Windows: **Start › "Edit the system environment variables" › Environment Variables**.

| Variable | Value |
|---|---|
| `ANDROID_HOME` | The SDK root, e.g. `C:\Users\<you>\AppData\Local\Android\Sdk`. Not its `platform-tools` subfolder. |
| `JAVA_HOME` | The JDK 17 folder, e.g. `C:\Program Files\Java\jdk-17` |
| `Path` | Add `%ANDROID_HOME%\platform-tools` and `%JAVA_HOME%\bin` |

Turn on long paths: native build paths go over 260 characters. In PowerShell **as administrator**:

```powershell
New-ItemProperty -Path HKLM:\SYSTEM\CurrentControlSet\Control\FileSystem -Name LongPathsEnabled -Value 1 -PropertyType DWORD -Force
```

Close and reopen every terminal (and VS Code) after these changes.

## 3. Check the setup

In a new PowerShell:

```powershell
java -version          # must say 17
echo $env:ANDROID_HOME # the SDK root
adb version
node -v                # v22.13+ or v24.3+

'build-tools\36.0.0', 'build-tools\37.0.0', 'ndk\27.1.12297006', 'cmake\3.31.6', 'platforms\android-37.0', 'platform-tools\adb.exe' |
	ForEach-Object { '{0,-26} {1}' -f $_, (Test-Path "$env:ANDROID_HOME\$_") }
```

Every line of the last command must end in `True`.

If you build from Android Studio, set **Settings › Build, Execution, Deployment › Build Tools › Gradle › Gradle JDK** to `JAVA_HOME`. Android Studio's own bundled Java is a newer version.

## 4. Run the app on your phone

1. On the phone: **Settings › About phone**, tap **Build number** 7 times, then turn on **Developer options › USB debugging**.
2. Connect the phone by USB and accept the "Allow USB debugging" prompt on the phone.
3. `adb devices` must list it as `device`.
4. In this folder:

```powershell
npm install
npx expo run:android
```

The first run takes a while. It generates the `android/` folder, builds a debug app, installs it on the phone and starts Metro. Open the **aplink** app on the phone, not Expo Go. After that:

- JavaScript changes appear on the phone straight away through Metro (`npx expo start` if Metro isn't running).
- A new package with native code ("Cannot find native module 'X'") needs `npx expo run:android` again.
- The app always talks to the live server: `SERVER` in `src/config.js`.

## 5. Release builds

```powershell
npm run build:release   # the arm64-v8a APK and the App Bundle (.aab) for Google Play, in one Gradle run
npm run build:apk       # only the APK
```

The builds are moved to `apks\app\build\` in this folder. They are named after the folder, `app`, and the `version` in `app.json`:
- `app-<version>-arm64-v8a.apk`: the APK for modern phones (64-bit ARM). Other processor types get no APK: add them to `APK_ABIS` in `plugins/with-android-abi-splits.js` if needed.
- `app-<version>.aab`: the bundle for Google Play, with all four processor types; Play makes the per-phone downloads itself.

A new APK replaces the old APK there, a new bundle the old bundle. Every Play upload needs a higher `android.versionCode` in `app.json`.

After a change to the icon, splash, `app.json` or the plugins, regenerate `android/` first: `npx expo prebuild --platform android --clean`.

### Signing for Google Play

Google Play accepts only builds signed with the upload key. Release builds use it when your own `%USERPROFILE%\.gradle\gradle.properties` (outside the repository) names it:

```properties
APLINK_UPLOAD_STORE_FILE=C:/Users/<you>/.android-keys/aplink-upload.jks
APLINK_UPLOAD_KEY_ALIAS=upload
APLINK_UPLOAD_STORE_PASSWORD=<the key password>
APLINK_UPLOAD_KEY_PASSWORD=<the same password>
```

Use forward slashes in the path. Without these lines, release builds are signed with the debug key: they install on a phone, but Google Play refuses them. Never commit the key or its password, and keep a backup of both.

The key is made once, before the first upload:

```powershell
New-Item -ItemType Directory -Force "$env:USERPROFILE\.android-keys"
& "$env:JAVA_HOME\bin\keytool.exe" -genkeypair -v -storetype PKCS12 -keystore "$env:USERPROFILE\.android-keys\aplink-upload.jks" -alias upload -keyalg RSA -keysize 2048 -validity 10000
```

## Signing in

The app never sees the password. **Sign in** shows a code and opens the website, where you sign in as usual and approve that code. The app then gets its own token. **Sign out** on the More tab revokes the token on the server.

This is OAuth's device flow on the server's Passport. The app's client is made by the server migration `create_mobile_app_client`, and its id is in the server's `config/services.php` and in `src/config.js`.

## Where things are

- `src/app/`: the screens (Expo Router: every file is a screen)
- `src/store/`: the data, in zustand stores filled by `/api/init`, as the website's Vuex stores are
- `src/live.js`: the server's pushes over Reverb
- `src/lib/`: device rules, icons and times, ported from the website
- `src/theme.js`: the colours, the same as the website's

## Good to know

- **`android/` is generated** (`npx expo prebuild`) and not in git. Don't edit it by hand: native settings go into `app.json` or into a config plugin in `plugins/`. `npx expo prebuild --platform android --clean` regenerates it.
- **`plugins/with-android-cmake.js`** points the build at CMake 3.31.6 on Windows.
- **`plugins/with-android-abi-splits.js`** makes the per-processor release APKs.
- **`plugins/with-android-signing.js`** signs release builds with the upload key named in `gradle.properties`.
- **Add packages with `npx expo install <package>`**, which picks the versions that fit the Expo SDK.
- **After an Expo upgrade**, the required versions may change. Check `node_modules/react-native/gradle/libs.versions.toml` (`compileSdk`, `buildTools`, `ndkVersion`), and the error messages of the first build, then update this file.

## Troubleshooting

| Problem | Fix |
|---|---|
| Prebuild stops: "CMake 3.31.6 is not installed" | Install CMake 3.31.6 in SDK Manager (Show Package Details). |
| `ninja: error: mkdir(...): No such file or directory` | The build used CMake 3.22.1. Install 3.31.6, turn on long paths (step 2), then run `npx expo prebuild --platform android` again. |
| "NDK licence not accepted" or NDK not found | `ANDROID_HOME` points at `platform-tools` instead of the SDK root. |
| Gradle complains about the Java version | `java -version` and `JAVA_HOME` must both be JDK 17. Reopen the terminal. |
| `gradlew` is "not recognized" | Use `.\gradlew.bat` inside the `android` folder. |
| "Cannot find native module 'X'" on the phone | The installed build is older than a new native package. Run `npx expo run:android` again. |
| The phone isn't listed by `adb devices` | Check USB debugging and the prompt on the phone, set the USB mode to File transfer, and install the Google USB Driver. |
| The emulator doesn't start | Install the hypervisor driver (step 1), or test on a phone. |
