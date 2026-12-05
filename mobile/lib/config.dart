// WHERE THE API IS. Set it when running the app:
//
//   flutter run --dart-define=API_BASE_URL=http://192.168.1.20:8000/api/v1
//
// Defaults:
// - Android emulator: 10.0.2.2 is "this computer" as seen from inside the emulator.
// - A real phone needs the computer's Wi-Fi address (ipconfig shows it) and the
//   server started with:  php artisan serve --host=0.0.0.0 --port=8000
class Config {
  static const apiBaseUrl = String.fromEnvironment('API_BASE_URL', defaultValue: 'http://10.0.2.2:8000/api/v1');

  // Calauan's town center: where maps start before a place or location is known
  static const calauanLat = 14.1467;
  static const calauanLng = 121.3167;
}
