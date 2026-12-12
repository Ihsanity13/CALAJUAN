<?php

namespace App\Support;

use Closure;

// THE SIMPLE CHECKS MANY FORMS SHARE: a name is made of letters, a phone number has enough
// digits... Used by the form requests (website and app alike). Each *_PATTERN is the same
// check for the browser (<x-input check="person">), so people see the message before sending;
// the app has them in mobile/lib/validators.dart.
class FormRules
{
    // People: letters (ñ and é too), spaces and . , ' - and at least two letters
    public const PERSON_PATTERN = "(?=(.*\\p{L}){2})[\\p{L}\\p{M} .,'’\\-]+";

    public const PERSON_MESSAGE = 'Enter your name using letters. Numbers and symbols aren\'t allowed.';

    // Places, businesses, types, addresses: anything, as long as there are letters in it
    // ("7-Eleven" is fine, "12345" isn't)
    public const WORDS_PATTERN = '.*\\p{L}.*';

    public const WORDS_MESSAGE = 'Use words here, not only numbers or symbols.';

    // 7 digits (a landline without the area code) to 15 (the longest there is)
    public const PHONE_PATTERN = '(?=(\\D*\\d){7,15}\\D*$)[0-9+\\(\\)\\-\\s\\/]+';

    public const PHONE_MESSAGE = 'Enter a full phone number, like 0917 123 4567.';

    // Laravel's "email" rule accepts maria@gmail; a real address ends in .com, .ph...
    public const EMAIL_PATTERN = '.+@.+\\.\\p{L}{2,}';

    public const EMAIL_MESSAGE = 'Enter a full email address, like name@example.com.';

    // New passwords only (signing up, changing, resetting). Old ones still log in.
    public const PASSWORD_PATTERN = '.*\\p{L}.*';

    public const PASSWORD_MESSAGE = 'Use at least one letter. A password of only numbers is easy to guess.';

    public const REGISTRATION_PATTERN = '(?=.*\\d)[A-Za-z0-9\\-\\/ ]{3,}';

    public const REGISTRATION_MESSAGE = 'Enter the number as it\'s written on your permit: letters, numbers, spaces, - and /.';

    // For <x-input check="person">: the pattern and its message
    public static function browser(string $check): array
    {
        return match ($check) {
            'person' => [self::PERSON_PATTERN, self::PERSON_MESSAGE],
            'words' => [self::WORDS_PATTERN, self::WORDS_MESSAGE],
            'phone' => [self::PHONE_PATTERN, self::PHONE_MESSAGE],
            'email' => [self::EMAIL_PATTERN, self::EMAIL_MESSAGE],
            'password' => [self::PASSWORD_PATTERN, self::PASSWORD_MESSAGE],
            'registration' => [self::REGISTRATION_PATTERN, self::REGISTRATION_MESSAGE],
        };
    }

    public static function person(): Closure
    {
        return self::matches(self::PERSON_PATTERN, self::PERSON_MESSAGE);
    }

    public static function words(): Closure
    {
        return self::matches(self::WORDS_PATTERN, self::WORDS_MESSAGE);
    }

    public static function phone(): Closure
    {
        return self::matches(self::PHONE_PATTERN, self::PHONE_MESSAGE);
    }

    public static function email(): Closure
    {
        return self::matches(self::EMAIL_PATTERN, self::EMAIL_MESSAGE);
    }

    public static function newPassword(): Closure
    {
        return self::matches(self::PASSWORD_PATTERN, self::PASSWORD_MESSAGE);
    }

    public static function registrationNumber(): Closure
    {
        return self::matches(self::REGISTRATION_PATTERN, self::REGISTRATION_MESSAGE);
    }

    // The whole value must fit the pattern, as in the browser. ("s": descriptions have line breaks)
    private static function matches(string $pattern, string $message): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($pattern, $message) {
            if (! is_string($value) || preg_match('~^(?:' . $pattern . ')$~Dsu', $value) !== 1) {
                $fail($message);
            }
        };
    }
}
