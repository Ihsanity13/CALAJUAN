# Releasing the phone app (Android APK)

How to build the Calajuan app as one APK file that anyone can install on an Android
phone and that talks to the live site.

## Build

From the `mobile` folder:

```sh
flutter build apk --release --dart-define=API_BASE_URL=https://calajuan.onrender.com/api/v1
```

The file appears at `mobile/build/app/outputs/flutter-apk/app-release.apk` (about 56 MB).

For a copy that uses **staging** instead, swap the address for
`https://calajuan-staging.onrender.com/api/v1`. Without `--dart-define` the app looks for
`php artisan serve` on your computer, which only works on the emulator.

Before each new release, raise `version:` in `mobile/pubspec.yaml`, for example
`0.2.0+2` to `0.3.0+3`. Android only installs an update over an older copy when the
number after `+` is higher.

## Installing on a phone

1. Send the APK to the phone (Google Drive, Messenger, USB cable).
2. Open it on the phone. Android asks to allow installing from that app the first time;
   allow it.
3. If Google Play Protect warns that it doesn't know the app, choose
   **More details → Install anyway**. That warning appears for any app not from the Play Store.

## The signing key

Android only accepts an update signed with the same key as the copy already installed.
The key lives in two files in `mobile/android`, both kept out of git:

| File | What it is |
|---|---|
| `upload-keystore.jks` | The key itself |
| `key.properties` | Its password and alias, read by `android/app/build.gradle.kts` |

`key.properties` looks like this:

```properties
storePassword=<the password>
keyPassword=<the same password>
keyAlias=upload
storeFile=upload-keystore.jks
```

**Keep a copy of both files and the password somewhere safe** (a password manager or a
private drive). If they're lost, a new key works for fresh installs, but phones that have
the old copy must uninstall it before installing the new one.

Without `key.properties` the build still works, but it signs with Flutter's debug key,
which is fine for testing only.

## Why lint is turned off for release builds

`mobile/android/build.gradle.kts` turns off Android's `lintVital` checks. They crash on a
bug inside the `image_picker_android` plugin (a `NoSuchMethodError` in lint's own
parser), not on our code. The Flutter analyzer (`flutter analyze`) still checks the Dart
code. Remove the switch once a newer Android Gradle plugin fixes the bug.
