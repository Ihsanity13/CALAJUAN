import 'package:geolocator/geolocator.dart';

// WHERE THE PHONE IS, for distances and directions.
// Every way it can fail becomes a message a visitor can act on.
class LocationProblem implements Exception {
  LocationProblem(this.message, {this.canOpenSettings = false});
  final String message;
  final bool canOpenSettings; // permission denied for good: only the settings can fix it

  @override
  String toString() => message;
}

class Location {
  // Already allowed? Then we can use it without asking (like the website's home page).
  static Future<bool> isAllowed() async {
    final LocationPermission permission;
    try {
      permission = await Geolocator.checkPermission();
    } catch (_) {
      return false;
    }
    return permission == LocationPermission.always || permission == LocationPermission.whileInUse;
  }

  // Asks for permission if needed, then reads the position.
  static Future<(double, double)> current() async {
    try {
      return await _read();
    } on LocationProblem {
      rethrow;
    } catch (_) {
      // The phone itself failed (no Google services, a request already open...)
      throw LocationProblem('We couldn\'t find your location just now. Try again in a moment.');
    }
  }

  static Future<(double, double)> _read() async {
    if (!await Geolocator.isLocationServiceEnabled()) {
      throw LocationProblem('Your phone\'s location is turned off. Turn it on and try again.');
    }

    var permission = await Geolocator.checkPermission();
    if (permission == LocationPermission.denied) {
      permission = await Geolocator.requestPermission();
    }
    if (permission == LocationPermission.denied) {
      throw LocationProblem('Calajuan needs your location for this. You can still use Google Maps.');
    }
    if (permission == LocationPermission.deniedForever) {
      throw LocationProblem('Location is blocked for Calajuan. Allow it in your phone\'s settings.', canOpenSettings: true);
    }

    try {
      final position = await Geolocator.getCurrentPosition(
        locationSettings: const LocationSettings(accuracy: LocationAccuracy.high, timeLimit: Duration(seconds: 15)),
      );
      return (position.latitude, position.longitude);
    } catch (_) {
      // A recent position is better than nothing (indoors, weak GPS)
      final last = await Geolocator.getLastKnownPosition();
      if (last != null) return (last.latitude, last.longitude);
      throw LocationProblem('We couldn\'t find your location just now. Try again in a moment.');
    }
  }

  static Future<void> openSettings() => Geolocator.openAppSettings();
}
