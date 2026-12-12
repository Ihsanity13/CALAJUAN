import 'dart:io';

import 'package:calajuan/api/api_client.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

// Whatever comes back (or doesn't), screens get an ApiException with words fit to show.
void main() {
  ApiClient answering(Future<http.Response> Function(http.Request request) handler) =>
      ApiClient(client: MockClient(handler), baseUrl: 'https://example.test/api/v1');

  Future<ApiException> failure(Future<Object?> call) async {
    try {
      await call;
    } on ApiException catch (e) {
      return e;
    }
    fail('It should have failed.');
  }

  test('no internet: reading is tried twice, saving only once', () async {
    var tries = 0;
    final api = answering((_) async {
      tries++;
      throw const SocketException('no route');
    });

    final reading = await failure(api.get('/places'));
    expect(reading.isOffline, isTrue);
    expect(reading.message, contains('internet connection'));
    expect(tries, 2);

    tries = 0;
    await failure(api.post('/plans'));
    expect(tries, 1);
  });

  test('a connection that can\'t be trusted counts as no connection', () async {
    final api = answering((_) async => throw const HandshakeException('bad certificate'));
    expect((await failure(api.post('/x'))).isOffline, isTrue);
  });

  test('a server that is waking up is asked again', () async {
    var tries = 0;
    final api = answering((_) async => ++tries == 1 ? http.Response('<html>Bad gateway</html>', 502) : http.Response('{"data": 1}', 200));
    expect(await api.get('/places'), {'data': 1});
  });

  test('a Wi-Fi log-in page instead of data', () async {
    final api = answering((_) async => http.Response('<html>Welcome to Cafe WiFi</html>', 200));
    expect((await failure(api.get('/places'))).message, contains('Wi-Fi'));
  });

  test('server errors are put in plain words, our own explanations are kept', () async {
    Future<String> said(int status, String body) async =>
        (await failure(answering((_) async => http.Response(body, status)).post('/x'))).message;

    expect(await said(500, '{"message": "Server Error"}'), contains('on our side'));
    expect(await said(500, '<html></html>'), contains('on our side'));
    expect(await said(503, '{"message": "We can\'t save your file."}'), 'We can\'t save your file.');
    expect(await said(413, ''), contains('too big'));
    expect(await said(422, '{"message": ["odd"]}'), 'Please check the form.');
    expect(await said(409, '{"message": "Already decided."}'), 'Already decided.');
  });

  test('a file that is gone from the phone', () async {
    final api = answering((_) async => http.Response('{}', 200));
    final e = await failure(api.multipart('/me/photo', fields: const {}, files: [UploadFile('photo', 'no/such/file.jpg')]));
    expect(e.message, contains('Choose it again'));
  });

  test('any other error becomes one the screens can show', () {
    expect(ApiException.from(TypeError()).message, contains('Something went wrong in the app'));
  });
}
