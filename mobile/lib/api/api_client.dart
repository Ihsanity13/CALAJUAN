import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:http/http.dart' as http;

import '../config.dart';

// What went wrong with a request, in words the screens can show.
// fieldErrors: the server's form errors (422), {'email': 'The email has already been taken.'}
class ApiException implements Exception {
  ApiException(this.message, {this.status = 0, this.fieldErrors = const {}, this.body});

  // Any error as one the screens can show. Anything that isn't ours is a surprise, like an
  // answer in a shape this version of the app doesn't know: noted for us, plain words for them.
  factory ApiException.from(Object error, [StackTrace? stack]) {
    if (error is ApiException) return error;
    debugPrint('Unexpected error: $error\n${stack ?? ''}');
    return ApiException('Something went wrong in the app. Try again, or update Calajuan if it keeps happening.', status: -1);
  }

  final String message;
  final int status; // 0 = never reached the server
  final Map<String, String> fieldErrors;
  final Map<String, dynamic>? body;

  bool get isOffline => status == 0;
  bool get isUnauthorized => status == 401;
  // Saving or reviewing before opening the "Confirm your email" link
  bool get isUnconfirmedEmail => status == 403 && body?['message'] == ApiClient.unconfirmedEmail;

  // The error for one form field; also matches "photos.0" for "photos"
  String? field(String name) =>
      fieldErrors[name] ?? fieldErrors.entries.where((e) => e.key.startsWith('$name.')).map((e) => e.value).firstOrNull;

  @override
  String toString() => message;
}

// A file to upload with a form: the permit, or a place photo
class UploadFile {
  UploadFile(this.field, this.path);
  final String field; // e.g. 'permit_document' or 'photos[]'
  final String path;
}

// THE ONE PLACE THAT TALKS TO THE SERVER (docs/api.md).
// Every request sends "Accept: application/json" and, when logged in, the token.
// Answers come back as decoded JSON; anything else becomes an ApiException.
class ApiClient {
  ApiClient({http.Client? client, String? baseUrl}) : _http = client ?? http.Client(), baseUrl = baseUrl ?? Config.apiBaseUrl;

  final http.Client _http;
  final String baseUrl;
  String? token;

  // Called when the server says the token is no longer good (401), so the app logs out
  void Function()? onUnauthorized;

  static const _timeout = Duration(seconds: 30);

  // The server's answer when a visitor hasn't confirmed their email yet
  static const unconfirmedEmail = 'Your email address is not verified.';

  Uri _uri(String path, [Map<String, dynamic>? query]) {
    final params = <String, dynamic>{};
    query?.forEach((key, value) {
      if (value == null) return;
      if (value is List) {
        if (value.isNotEmpty) params['$key[]'] = value.map((v) => '$v').toList();
      } else {
        params[key] = '$value';
      }
    });
    final uri = Uri.parse('$baseUrl$path');
    return params.isEmpty ? uri : uri.replace(queryParameters: params);
  }

  Map<String, String> get _headers => {'Accept': 'application/json', if (token != null) 'Authorization': 'Bearer $token'};

  Future<Map<String, dynamic>> get(String path, {Map<String, dynamic>? query}) =>
      _send(() => _http.get(_uri(path, query), headers: _headers), retry: true);

  Future<Map<String, dynamic>> post(String path, [Map<String, dynamic>? body]) =>
      _send(() => _http.post(_uri(path), headers: {..._headers, 'Content-Type': 'application/json'}, body: jsonEncode(body ?? {})));

  Future<Map<String, dynamic>> put(String path, [Map<String, dynamic>? body]) =>
      _send(() => _http.put(_uri(path), headers: {..._headers, 'Content-Type': 'application/json'}, body: jsonEncode(body ?? {})));

  Future<Map<String, dynamic>> patch(String path, [Map<String, dynamic>? body]) =>
      _send(() => _http.patch(_uri(path), headers: {..._headers, 'Content-Type': 'application/json'}, body: jsonEncode(body ?? {})));

  // A body only when the server needs one (deleting the account asks for the password)
  Future<Map<String, dynamic>> delete(String path, [Map<String, dynamic>? body]) => _send(
    () => body == null
        ? _http.delete(_uri(path), headers: _headers)
        : _http.delete(_uri(path), headers: {..._headers, 'Content-Type': 'application/json'}, body: jsonEncode(body)),
  );

  // A form with files (multipart/form-data). PHP can't read files sent with PUT,
  // so edits go as POST with _method=PUT (method: 'PUT').
  Future<Map<String, dynamic>> multipart(
    String path, {
    required Map<String, dynamic> fields,
    List<UploadFile> files = const [],
    String method = 'POST',
  }) {
    return _send(() async {
      final request = http.MultipartRequest('POST', _uri(path))..headers.addAll(_headers);
      if (method != 'POST') request.fields['_method'] = method;
      _flatten(fields).forEach((key, value) => request.fields[key] = value);
      for (final file in files) {
        request.files.add(await http.MultipartFile.fromPath(file.field, file.path));
      }
      return http.Response.fromStream(await _http.send(request).timeout(const Duration(seconds: 90)));
    }, timeout: const Duration(seconds: 120));
  }

  // Raw bytes, for the permit document (admins)
  Future<List<int>> download(String url) async {
    try {
      final response = await _http.get(Uri.parse(url), headers: _headers).timeout(const Duration(seconds: 60));
      if (response.statusCode >= 400) throw _error(response);
      return response.bodyBytes;
    } on ApiException {
      rethrow;
    } catch (_) {
      throw ApiException('Couldn\'t download the file. Check your connection.');
    }
  }

  // {'hours': {1: {'open': true}}, 'interests': [1, 2]}
  //   => {'hours[1][open]': '1', 'interests[0]': '1', 'interests[1]': '2'}
  Map<String, String> _flatten(Map<String, dynamic> data, [String prefix = '']) {
    final out = <String, String>{};
    data.forEach((key, value) {
      final name = prefix.isEmpty ? key : '$prefix[$key]';
      if (value == null) {
        out[name] = '';
      } else if (value is Map) {
        out.addAll(_flatten(value.map((k, v) => MapEntry('$k', v)), name));
      } else if (value is List) {
        for (var i = 0; i < value.length; i++) {
          out['$name[$i]'] = '${value[i]}';
        }
      } else if (value is bool) {
        out[name] = value ? '1' : '0';
      } else {
        out[name] = '$value';
      }
    });
    return out;
  }

  // retry: one more try when nothing came back or the server is just starting (it sleeps
  // at night and needs up to a minute). Only for reading: a save could happen twice.
  Future<Map<String, dynamic>> _send(Future<http.Response> Function() request, {Duration timeout = _timeout, bool retry = false}) async {
    if (retry) {
      try {
        return await _send(request, timeout: timeout);
      } on ApiException catch (e) {
        if (!e.isOffline && e.status != 502 && e.status != 504) rethrow;
        await Future<void>.delayed(const Duration(seconds: 1));
      }
    }

    final http.Response response;
    try {
      response = await request().timeout(timeout);
    } on TimeoutException {
      throw ApiException('Calajuan is taking long to answer. It may be waking up, so try again in a minute.');
    } on PathNotFoundException {
      throw ApiException('A file you chose is gone from this phone. Choose it again.', status: -1);
    } on IOException {
      // No connection, or one that can't be trusted (a Wi-Fi log-in page, a wrong phone date)
      throw ApiException('Can\'t reach Calajuan. Check your internet connection.');
    } on http.ClientException {
      throw ApiException('Can\'t reach Calajuan. Check your internet connection.');
    }

    if (response.statusCode >= 200 && response.statusCode < 300) {
      if (response.body.isEmpty) return {};
      final Object? decoded;
      try {
        decoded = jsonDecode(utf8.decode(response.bodyBytes));
      } on FormatException {
        // A web page instead of data: usually a Wi-Fi that wants you to log in first
        throw ApiException('Can\'t reach Calajuan. If this Wi-Fi asks you to log in, open your browser first.');
      }
      return decoded is Map<String, dynamic> ? decoded : {'data': decoded};
    }

    final error = _error(response);
    if (error.isUnauthorized && token != null) onUnauthorized?.call();
    throw error;
  }

  ApiException _error(http.Response response) {
    Map<String, dynamic>? body;
    try {
      final decoded = jsonDecode(utf8.decode(response.bodyBytes));
      if (decoded is Map<String, dynamic>) body = decoded;
    } catch (_) {}

    final fieldErrors = <String, String>{};
    final errors = body?['errors'];
    if (errors is Map) {
      errors.forEach((key, value) {
        if (value is List && value.isNotEmpty) fieldErrors['$key'] = '${value.first}';
      });
    }

    final status = response.statusCode;
    final said = body?['message'];
    final serverMessage = said is String && said.isNotEmpty ? said : null;
    final message = switch (status) {
      422 => fieldErrors.values.firstOrNull ?? serverMessage ?? 'Please check the form.',
      401 => 'Please log in again.',
      403 when serverMessage == unconfirmedEmail =>
        'Confirm your email first: open the link we sent you. You can send it again from Home.',
      403 =>
        (serverMessage != null && serverMessage != 'Forbidden' && serverMessage != 'This action is unauthorized.')
            ? serverMessage
            : 'You don\'t have access to this.',
      404 => 'This isn\'t available any more.',
      429 => 'Too many tries. Wait a minute, then try again.',
      413 => 'Those files are too big to send together. Send fewer or smaller ones.',
      >= 500 => (serverMessage == 'Server Error' ? null : serverMessage) ?? 'Something went wrong on our side. Try again later.',
      _ => serverMessage ?? 'Something went wrong. Try again.',
    };

    return ApiException(message, status: status, fieldErrors: fieldErrors, body: body);
  }
}
