<?php
require_once __DIR__ . '/mail.php';
function emailInput($email): string
{
    $email = strtolower(field($email, 190));
    ensure(filter_var($email, FILTER_VALIDATE_EMAIL), 'Enter a valid email address.');
    return $email;
}

function phoneInput($phone): string
{
    $phone = field($phone, 30);
    ensure(
        preg_match('/^\+?[0-9 ()-]+$/D', $phone) && strlen(preg_replace('/\D/', '', $phone)) >= 7,
        'Enter a valid contact number.',
    );
    return $phone;
}

function newHash($password, $confirm): string
{
    ensure(
        is_string($password) &&
            strlen($password) >= 12 &&
            strlen($password) <= 72 &&
            !str_contains($password, "\0"),
        'Use a password with 12–72 bytes.',
    );
    ensure($password === $confirm, 'Passwords do not match.');
    return password_hash($password, PASSWORD_DEFAULT);
}

function account($name, $email, $hash, $role = 'customer', $job = ''): int
{
    return transaction(function () use ($name, $email, $hash, $role, $job) {
        $name = field($name);
        $email = emailInput($email);
        $roleId = val('SELECT id FROM roles WHERE name=? FOR UPDATE', [$role]);
        ensure($roleId);
        if ($role === 'admin') {
            ensure(
                !val('SELECT COUNT(*) FROM user_roles WHERE role_id=?', [$roleId]),
                'Administrator already initialized.',
            );
        }
        ensure(
            !val('SELECT id FROM users WHERE email=?', [$email]),
            'This email is already registered.',
        );
        run('INSERT INTO users(name,email,password_hash) VALUES(?,?,?)', [$name, $email, $hash]);
        $uid = (int) db()->lastInsertId();
        run('INSERT INTO user_roles VALUES(?,?)', [$uid, $roleId]);
        if ($role === 'customer') {
            run("INSERT INTO guests(user_id,name,email,phone) VALUES(?,?,?,'')", [
                $uid,
                $name,
                $email,
            ]);
        } else {
            run('INSERT INTO staff VALUES(?,?)', [$uid, field($job)]);
        }
        return $uid;
    });
}

function currentUser(): ?array
{
    if (!isset($_SESSION['uid'])) {
        return null;
    }
    $u = one(
        'SELECT u.id,u.name,u.email,r.name role,g.id guest_id,g.phone
         FROM users u
         JOIN user_roles x ON x.user_id=u.id
         JOIN roles r ON r.id=x.role_id
         LEFT
         JOIN guests g ON g.user_id=u.id
         WHERE u.id=? AND u.version=? AND u.active=1',
        [$_SESSION['uid'], $_SESSION['version']],
    );
    if (!$u) {
        $_SESSION = [];
        session_regenerate_id(true);
        go('auth/login');
    }
    return $u;
}

function rateLimit($key, $limit = 10): void
{
    $id = hash('sha256', $key . '|' . $_SERVER['REMOTE_ADDR']);
    run(
        'INSERT INTO attempts
         VALUES(?,NOW(),1) ON DUPLICATE KEY UPDATE hits=IF(started<NOW()-INTERVAL 15 MINUTE,1,hits+1),started=IF(hits=1,NOW(),started)',
        [$id],
    );
    ensure(
        val('SELECT hits FROM attempts WHERE bucket=?', [$id]) <= $limit,
        'Please wait 15 minutes before trying again.',
    );
}

function audit($action, $detail): void
{
    run('INSERT INTO audit_logs(actor,action,detail) VALUES(?,?,?)', [
        $_SESSION['uid'] ?? null,
        $action,
        $detail,
    ]);
}

function resetToken($email): ?string
{
    $uid = val('SELECT id FROM users WHERE email=? AND active=1', [$email]);
    if (!$uid) {
        return null;
    }
    $token = bin2hex(random_bytes(32));
    run('REPLACE INTO password_resets VALUES(?,?,NOW()+INTERVAL 30 MINUTE)', [
        $uid,
        hash('sha256', $token),
    ]);
    return $token;
}

function resetPassword($token, $hash): void
{
    transaction(function () use ($token, $hash) {
        $uid = val(
            'SELECT user_id FROM password_resets WHERE token_hash=? AND expires>NOW() FOR UPDATE',
            [hash('sha256', $token)],
        );
        ensure($uid, 'This link is invalid or expired. Request another reset.');
        run('UPDATE users SET password_hash=?,version=version+1 WHERE id=?', [$hash, $uid]);
        run('DELETE FROM password_resets WHERE user_id=?', [$uid]);
    });
}

function dashboard($user): string
{
    return $user['role'] === 'customer' ? 'customer/dashboard' : 'admin/dashboard';
}

function requireRole($user, $roles): void
{
    if (!$user) {
        go('auth/login');
    }
    if (!in_array($user['role'], $roles, true)) {
        http_response_code(403);
        throw new InputError('Access denied.');
    }
}

function signOut(): never
{
    $_SESSION = [];
    session_destroy();
    setcookie(session_name(), '', time() - 3600, '/');
    go('auth/login');
}
