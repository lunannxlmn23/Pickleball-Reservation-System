<?php

final class RegistrationError extends RuntimeException {}

function registrationFields(): array
{
    $fullname = trim(postString('fullname'));
    // Keep registration fields distinct from the database connection variables.
    $appUsername = trim(postString('username'));
    $email = trim(postString('email'));
    $plainPassword = postString('password');
    $confirmPassword = postString('confirm_password');

    if ($fullname === '' || $appUsername === '' || $email === '' || $plainPassword === '' || $confirmPassword === '') {
        throw new RegistrationError('Please complete all fields.');
    }
    if (!preg_match('/\A.{1,200}\z/u', $fullname) || str_contains($fullname, "\0")) {
        throw new RegistrationError('Please enter a valid full name of up to 200 characters.');
    }
    if (!preg_match('/\A[A-Za-z0-9_]{3,50}\z/', $appUsername)) {
        throw new RegistrationError('Username must be 3 to 50 characters and contain only letters, numbers, or underscores.');
    }
    if (strlen($email) > 200 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new RegistrationError('Please enter a valid email address.');
    }
    if (strlen($plainPassword) < 8 || strlen($plainPassword) > AUTH_BCRYPT_MAX_BYTES || str_contains($plainPassword, "\0")) {
        throw new RegistrationError('Use a password between 8 and ' . AUTH_BCRYPT_MAX_BYTES . ' bytes with no null characters.');
    }
    if ($plainPassword !== $confirmPassword) {
        throw new RegistrationError('Passwords do not match.');
    }

    return [$fullname, $appUsername, $email, $plainPassword];
}
