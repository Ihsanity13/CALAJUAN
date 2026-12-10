# Calajuan mobile app

The Flutter app for Calajuan. It talks to the Laravel API in this repository (`/api/v1`,
documented in [../docs/api.md](../docs/api.md)). One app serves everyone; it shows the right
screens for the role you log in with:

| Role | Screens |
|---|---|
| Visitor | Home (weather, recommendations, featured), Explore, Saved, Profile; place pages with directions and reviews |
| Business owner | Verification, then My places (add, edit, photos, withdraw changes) |
| Admin | Dashboard, Approvals (businesses, new places, changes), all Places, place types and interests |

## Run it

You need Flutter (3.50 or newer) and the Laravel app running.

### On the Android emulator

```sh
php artisan serve --port=8000        # in the Laravel folder
cd mobile
flutter run                          # the app uses http://10.0.2.2:8000/api/v1 by default
```

`10.0.2.2` is how the emulator reaches your computer.

### On a real Android phone

1. On the phone, turn on **Developer options**, then **USB debugging**, and plug it in.
2. Find your computer's Wi-Fi address with `ipconfig` (for example `192.168.1.20`).
   The phone must be on the same Wi-Fi.
3. Start Laravel so other devices can reach it:

   ```sh
   php artisan serve --host=0.0.0.0 --port=8000
   ```

   If Windows asks about the firewall, allow PHP on private networks.
4. Run the app with that address:

   ```sh
   flutter run --dart-define=API_BASE_URL=http://192.168.1.20:8000/api/v1
   ```

### A copy to share (APK)

To build one APK file that installs on any Android phone and uses the live site, see
[docs/app-release.md](../docs/app-release.md).

Photos: during development the server names itself `localhost` in photo links. The app
swaps that for the API's address, so photos show on the phone too.

## Notes

- **Plain http** is allowed in debug builds only, for `php artisan serve`. Release builds need https.
- **Location** is asked for only when a feature needs it: "Use my location", directions, or "Go to my location" when pinning a place.
- **Directions** use the server's TomTom key; the app never sees it.
- **Light and dark:** the app follows the phone's setting until the user flips the pineapple switch
  (Profile or Account tab, and the login screen); then the choice is kept on that phone.
- **Fonts:** Young Serif and Figtree, bundled (SIL Open Font License, see `assets/fonts`).
