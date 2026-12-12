import 'package:calajuan/validators.dart';
import 'package:flutter_test/flutter_test.dart';

// The same examples as the website's tests/Feature/FormRulesTest.php
void main() {
  test('names of people', () {
    for (final ok in ['Maria Reyes', 'José Peña', 'Ana-Liza D\'Cruz', 'Juan Dela Cruz Jr.', 'Ng']) {
      expect(checkPerson(ok), isNull, reason: ok);
    }
    for (final bad in ['', '12345', 'Juan123', 'J', '...', '<b>Ana</b>', '😀😀']) {
      expect(checkPerson(bad), isNotNull, reason: bad);
    }
  });

  test('names of places, phones, emails, permits and passwords', () {
    expect(checkWords('7-Eleven', empty: 'x'), isNull);
    expect(checkWords('12345', empty: 'x'), isNotNull);
    for (final ok in ['0917 123 4567', '+63 917 123 4567', '(049) 501-1234', '501 1234']) {
      expect(checkPhone(ok, empty: 'x'), isNull, reason: ok);
    }
    for (final bad in ['123', '-------', 'call me', '1234567890123456']) {
      expect(checkPhone(bad, empty: 'x'), isNotNull, reason: bad);
    }
    expect(checkEmail('maria@gmail.com'), isNull);
    expect(checkEmail('maria@gmail'), isNotNull);
    expect(checkRegistration('DTI-12345'), isNull);
    expect(checkRegistration('none'), isNotNull);
    expect(checkNewPassword('12345678'), isNotNull);
    expect(checkNewPassword('mango1234'), isNull);
    expect(optional(checkEmail)(''), isNull);
  });
}
