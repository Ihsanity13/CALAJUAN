// THE SAME SIMPLE CHECKS AS THE WEBSITE (app/Support/FormRules.php), so a form says what's
// wrong before it's sent. The server checks everything again. Each returns the message to
// show under the field, or null when it's fine.

final _letter = RegExp(r'\p{L}', unicode: true);
final _person = RegExp("^(?=(.*\\p{L}){2})[\\p{L}\\p{M} .,'’\\-]+\$", unicode: true);
final _phone = RegExp(r'^(?=(\D*\d){7,15}\D*$)[0-9+()\-\s/]+$');
final _email = RegExp(r'^[^@\s]+@[^@\s]+\.\p{L}{2,}$', unicode: true);
final _registration = RegExp(r'^(?=.*\d)[A-Za-z0-9\-/ ]{3,}$');

String? checkPerson(String? v) {
  final text = v?.trim() ?? '';
  if (text.isEmpty) return 'Enter your name.';
  return _person.hasMatch(text) ? null : 'Enter your name using letters. Numbers and symbols aren\'t allowed.';
}

// Names of places and businesses, addresses: "7-Eleven" is fine, "12345" isn't
String? checkWords(String? v, {required String empty}) {
  final text = v?.trim() ?? '';
  if (text.isEmpty) return empty;
  return _letter.hasMatch(text) ? null : 'Use words here, not only numbers or symbols.';
}

String? checkPhone(String? v, {required String empty}) {
  final text = v?.trim() ?? '';
  if (text.isEmpty) return empty;
  return _phone.hasMatch(text) ? null : 'Enter a full phone number, like 0917 123 4567.';
}

String? checkEmail(String? v) =>
    _email.hasMatch(v?.trim() ?? '') ? null : 'Enter a full email address, like name@example.com.';

String? checkRegistration(String? v) {
  final text = v?.trim() ?? '';
  if (text.isEmpty) return 'Enter the registration or permit number.';
  return _registration.hasMatch(text) ? null : 'Enter the number as it\'s written on your permit: letters, numbers, spaces, - and /.';
}

String? checkNewPassword(String? v) {
  if (v == null || v.length < 8) return 'Use at least 8 characters.';
  return _letter.hasMatch(v) ? null : 'Use at least one letter. A password of only numbers is easy to guess.';
}

// For fields that may stay empty
String? Function(String?) optional(String? Function(String? v) check) =>
    (v) => (v == null || v.trim().isEmpty) ? null : check(v);
