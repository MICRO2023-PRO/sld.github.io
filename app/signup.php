<?php
function createGuestAccount(array $data): void
{
    rateLimit('signup-create', 15);
    ensure(isset($data['agree']), 'Please accept the hotel policies.');
    account(
        field($data['name'] ?? ''),
        emailInput($data['email'] ?? ''),
        newHash($data['password'] ?? '', $data['confirm'] ?? ''),
    );
    unset($_SESSION['signup'], $_SESSION['signup_resend']);
}
