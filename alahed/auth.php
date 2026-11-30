<?php
require 'db.php';

$action = $_POST['action'] ?? '';

if ($action === 'login') {
    $university = trim($_POST['university'] ?? '');
    $login_id   = trim($_POST['login_id'] ?? '');
    $password   = trim($_POST['password'] ?? '');

    if ($university === '' || $login_id === '' || $password === '') {
        $_SESSION['auth_error'] = 'يرجى تعبئة جميع الحقول المطلوبة.';
        header("Location: index.php");
        exit;
    }

    $stmt = $conn->prepare("SELECT id, full_name, university, phone, email, password, role, account_status, is_frozen FROM users WHERE university = ? AND (full_name = ? OR phone = ?) LIMIT 1");
    $stmt->bind_param("sss", $university, $login_id, $login_id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    $validPass = false;
    if ($user) {
        if (password_verify($password, $user['password']) || hash_equals((string)$user['password'], $password)) {
            $validPass = true;
        }
    }

    if (!$user || !$validPass) {
        $_SESSION['auth_error'] = 'بيانات الدخول غير صحيحة أو الجامعة غير مطابقة.';
        header("Location: index.php");
        exit;
    }

    if ((int)($user['is_frozen'] ?? 0) === 1 && ($user['role'] ?? '') !== 'super_admin') {
        $_SESSION['auth_error'] = 'تم تجميدك من قبل مسؤول جامعتك';
        header("Location: index.php");
        exit;
    }

    if ($user['account_status'] !== 'approved') {
        $_SESSION['pending_user_id'] = (int)$user['id'];
        header("Location: index.php");
        exit;
    }

    $_SESSION['user_id']    = (int)$user['id'];
    $_SESSION['full_name']  = $user['full_name'];
    $_SESSION['university'] = $user['university'];
    $_SESSION['role']       = $user['role'];

    if (in_array($user['role'], ['super_admin', 'uni_admin'], true)) {
        header("Location: admin.php");
    } else {
        header("Location: index.php");
    }
    exit;
}

if ($action === 'register') {
    $full_name  = trim($_POST['full_name'] ?? '');
    $university = trim($_POST['university'] ?? '');
    $phone      = trim($_POST['phone'] ?? '');
    $email      = trim($_POST['email'] ?? '');
    $password   = trim($_POST['password'] ?? '');

    if ($full_name === '' || $university === '' || $phone === '' || $email === '' || $password === '') {
        $_SESSION['auth_error'] = 'يرجى تعبئة جميع الحقول المطلوبة.';
        header("Location: index.php?mode=register");
        exit;
    }

    if (!preg_match('/^07[0-9]{8}$/', $phone)) {
        $_SESSION['auth_error'] = 'رقم الهاتف يجب أن يبدأ بـ 07 ويتكون من 10 أرقام.';
        header("Location: index.php?mode=register");
        exit;
    }

    $chk = $conn->prepare("SELECT id FROM users WHERE phone = ? OR email = ? LIMIT 1");
    $chk->bind_param("ss", $phone, $email);
    $chk->execute();
    if ($chk->get_result()->fetch_assoc()) {
        $_SESSION['auth_error'] = 'رقم الهاتف أو البريد الإلكتروني مسجل مسبقاً.';
        header("Location: index.php?mode=register");
        exit;
    }

    $hashedPass = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO users (full_name, university, phone, email, password, role, account_status, is_frozen, unlocked_level, eval_status, submitted_at) VALUES (?, ?, ?, ?, ?, 'student', 'pending', 0, 1, 'studying', '-')");
    $stmt->bind_param("sssss", $full_name, $university, $phone, $email, $hashedPass);
    $stmt->execute();

    $_SESSION['pending_user_id'] = (int)$conn->insert_id;
    header("Location: index.php");
    exit;
}

if ($action === 'forgot_password') {
    $email = trim($_POST['email'] ?? '');
    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $u = $stmt->get_result()->fetch_assoc();

    if (!$u) {
        $_SESSION['auth_error'] = 'هذا البريد الإلكتروني غير مسجل لدينا.';
        header("Location: index.php?mode=forgot");
        exit;
    }

    $code = (string)random_int(100000, 999999);
    $_SESSION['reset_email'] = $email;
    $_SESSION['reset_code']  = $code;
    $_SESSION['auth_success'] = "تم توليد رمز التحقق: ($code) — أدخله مع كلمة السر الجديدة.";
    header("Location: index.php?mode=reset");
    exit;
}

if ($action === 'reset_password') {
    $email        = trim($_POST['email'] ?? '');
    $reset_code   = trim($_POST['reset_code'] ?? '');
    $new_password = trim($_POST['new_password'] ?? '');

    if ($email === '' || $reset_code === '' || $new_password === '') {
        $_SESSION['auth_error'] = 'يرجى تعبئة جميع الحقول.';
        header("Location: index.php?mode=reset");
        exit;
    }

    if (!isset($_SESSION['reset_code']) || $reset_code !== $_SESSION['reset_code'] || $email !== ($_SESSION['reset_email'] ?? '')) {
        $_SESSION['auth_error'] = 'رمز التحقق أو البريد الإلكتروني غير صحيح.';
        header("Location: index.php?mode=reset");
        exit;
    }

    $hashed = password_hash($new_password, PASSWORD_DEFAULT);
    $upd = $conn->prepare("UPDATE users SET password = ? WHERE email = ?");
    $upd->bind_param("ss", $hashed, $email);
    $upd->execute();

    unset($_SESSION['reset_code'], $_SESSION['reset_email']);
    $_SESSION['auth_success'] = 'تم تغيير كلمة السر بنجاح، يمكنك تسجيل الدخول الآن.';
    header("Location: index.php?mode=login");
    exit;
}

header("Location: index.php");
exit;
?>