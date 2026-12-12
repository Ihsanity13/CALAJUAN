import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../api/api_client.dart';
import '../api/models.dart';

// WHO IS LOGGED IN, and the lists every form needs (types, interests, choices).
// The token is kept in the phone's secure storage (Android Keystore / iOS Keychain),
// so the visitor stays logged in between app launches.
class AppState extends ChangeNotifier {
  AppState({ApiClient? api, FlutterSecureStorage? storage}) : api = api ?? ApiClient(), _storage = storage ?? const FlutterSecureStorage() {
    this.api.onUnauthorized = _forget;
  }

  final ApiClient api;
  final FlutterSecureStorage _storage;
  static const _tokenKey = 'calajuan_token';

  User? user;
  bool starting = true; // reading the saved token on launch
  // Logged in, but the account couldn't be loaded (offline at launch): RootGate offers "Try again"
  ApiException? startError;

  Options? options;
  List<PlaceType> categories = [];
  List<Interest> interests = [];

  bool get loggedIn => user != null;

  // Just signed up on this phone: visitors are offered the preferences setup once
  bool justRegistered = false;

  // CHANGE COUNTERS: screens showing saved places, preferences, reviews or an owner's
  // places watch these and reload when another screen changes something.
  int savedVersion = 0;
  int preferencesVersion = 0;
  int placesVersion = 0; // places, reviews, approvals (owners and admins)
  int reviewsVersion = 0; // the visitor's own reviews (their profile lists them)

  void savedChanged() {
    savedVersion++;
    notifyListeners();
  }

  void preferencesChanged() {
    preferencesVersion++;
    notifyListeners();
  }

  void reviewsChanged() {
    reviewsVersion++;
    notifyListeners();
  }

  void placesChanged() {
    placesVersion++;
    notifyListeners();
  }

  // ---- Start-up ----

  Future<void> start() async {
    if (!starting || startError != null) {
      starting = true;
      startError = null;
      notifyListeners();
    }
    try {
      final token = await _storage.read(key: _tokenKey);
      if (token != null) {
        api.token = token;
        await refreshUser();
      }
    } on ApiException catch (e) {
      // Offline: keep the saved token and offer to try again. Revoked: log out.
      if (e.isUnauthorized) {
        await _forget();
      } else {
        startError = e;
      }
    } catch (e, stack) {
      // The account came in a shape we can't read: keep the login, offer to try again.
      // Unreadable secure storage (rare, e.g. after restoring a backup): start fresh.
      if (api.token != null) {
        startError = ApiException.from(e, stack);
      } else {
        await _forget();
      }
    }
    starting = false;
    notifyListeners();
    // The lists aren't needed to show the first screen; load them in the background
    loadCatalog();
  }

  Future<void> loadCatalog({bool force = false}) async {
    if (options != null && !force) return;
    try {
      final results = await Future.wait([api.get('/options'), api.get('/categories'), api.get('/interests')]);
      options = Options.fromJson(Json.from(results[0]['data']));
      categories = (results[1]['data'] as List).map((e) => PlaceType.fromJson(Json.from(e))).toList();
      interests = (results[2]['data'] as List).map((e) => Interest.fromJson(Json.from(e))).toList();
      notifyListeners();
    } catch (e, stack) {
      ApiException.from(e, stack);
      // Screens that need them ask again (ensureCatalog)
    }
  }

  // For screens that can't work without the lists: throws if they can't be loaded
  Future<void> ensureCatalog() async {
    if (options == null) await loadCatalog(force: true);
    if (options == null) throw ApiException('Can\'t reach Calajuan. Check your internet connection.');
  }

  Future<void> refreshUser() async {
    final body = await api.get('/me');
    user = User.fromJson(Json.from(body['data']));
    notifyListeners();
  }

  // After the account settings change the name, email or photo
  void updateUser(User updated) {
    user = updated;
    notifyListeners();
  }

  // ---- Logging in and out ----

  Future<void> login(String email, String password) async {
    final body = await api.post('/auth/login', {'email': email, 'password': password, 'device_name': _deviceName});
    await _remember(body);
  }

  // fields: name, email, password, password_confirmation, account_type (+ business basics)
  Future<void> register(Map<String, dynamic> fields) async {
    final body = await api.post('/auth/register', {...fields, 'device_name': _deviceName});
    justRegistered = true;
    await _remember(body);
  }

  // FORGOT PASSWORD: the server emails a link to the website's "Choose a new password"
  // page. It answers the same whether or not the email has an account.
  Future<String> forgotPassword(String email) async {
    final body = await api.post('/auth/forgot-password', {'email': email});
    return body['message'] as String? ?? 'Check your email for a link.';
  }

  // "Send it again" for the Confirm your email link
  Future<String> resendConfirmation() async {
    final body = await api.post('/auth/verify-email');
    return body['message'] as String? ?? 'A new link is on its way.';
  }

  Future<void> logout() async {
    try {
      await api.post('/auth/logout');
    } catch (_) {
      // Offline: forget the token on this phone anyway
    }
    await _forget();
  }

  Future<void> _remember(Json body) async {
    api.token = body['token'] as String;
    try {
      await _storage.write(key: _tokenKey, value: api.token);
    } catch (_) {
      // The phone refused to keep it: logged in until the app closes
    }
    user = User.fromJson(Json.from(body['user']));
    notifyListeners();
  }

  // The account was deleted on the server: forget it on this phone
  Future<void> forgetDeletedAccount() => _forget();

  Future<void> _forget() async {
    api.token = null;
    user = null;
    startError = null;
    justRegistered = false;
    try {
      await _storage.delete(key: _tokenKey);
    } catch (_) {
      // Left behind: the server has already ended it, or refuses it at the next launch
    }
    notifyListeners();
  }

  // Shown in the server's token list ("Calajuan on Android")
  String get _deviceName => 'Calajuan on ${defaultTargetPlatform.name}';

  // ---- Small helpers for screens ----

  Interest? interestById(int id) => interests.where((i) => i.id == id).firstOrNull;
  PlaceType? categoryById(int id) => categories.where((c) => c.id == id).firstOrNull;
}
