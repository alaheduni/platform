<?php
require 'db.php';

$universities = [
    'الجامعة الهاشمية',
    'جامعة الزرقاء الخاصة',
    'جامعة الزيتونة الأردنية',
    'جامعة البلقاء التطبيقية (البوليتكنك)',
    'جامعة آل البيت'
];

if (isset($_GET['check_freeze'])) {
    header('Content-Type: application/json; charset=utf-8');
    $checkUid = (int)($_SESSION['user_id'] ?? 0);
    if ($checkUid <= 0) {
        echo json_encode(['frozen' => false]);
        exit;
    }

    $fStmt = $conn->prepare("SELECT is_frozen, role FROM users WHERE id = ? LIMIT 1");
    $fStmt->bind_param("i", $checkUid);
    $fStmt->execute();
    $fRow = $fStmt->get_result()->fetch_assoc();
    $frozenNow = $fRow && (int)($fRow['is_frozen'] ?? 0) === 1 && ($fRow['role'] ?? '') !== 'super_admin';
    echo json_encode(['frozen' => $frozenNow]);
    exit;
}

if (isset($_GET['check_approval'])) {
    header('Content-Type: application/json; charset=utf-8');
    $pendingId = (int)($_SESSION['pending_user_id'] ?? 0);
    if ($pendingId <= 0) {
        echo json_encode(['status' => 'none']);
        exit;
    }

    $stmt = $conn->prepare("SELECT id, full_name, university, role, account_status FROM users WHERE id = ?");
    $stmt->bind_param("i", $pendingId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if (!$row) {
        unset($_SESSION['pending_user_id']);
        echo json_encode(['status' => 'deleted']);
        exit;
    }

    if ($row['account_status'] === 'approved') {
        unset($_SESSION['pending_user_id']);
        $_SESSION['user_id'] = (int)$row['id'];
        $_SESSION['full_name'] = $row['full_name'];
        $_SESSION['university'] = $row['university'];
        $_SESSION['role'] = $row['role'];
        $redirect = in_array($row['role'], ['super_admin', 'uni_admin'], true) ? 'admin.php' : 'index.php';
        echo json_encode(['status' => 'approved', 'redirect' => $redirect]);
        exit;
    }

    echo json_encode(['status' => 'pending']);
    exit;
}

if (isset($_GET['cancel_pending'])) {
    unset($_SESSION['pending_user_id']);
    header("Location: index.php");
    exit;
}

$isSuperAdminPreview = isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'super_admin' && ($_GET['preview'] ?? '') === '1';

if (isset($_SESSION['user_id']) && in_array($_SESSION['role'] ?? '', ['super_admin', 'uni_admin'], true) && !$isSuperAdminPreview) {
    header("Location: admin.php");
    exit;
}

$isLoggedIn = isset($_SESSION['user_id']);
$pendingUser = null;

if (!$isLoggedIn && isset($_SESSION['pending_user_id'])) {
    $pid = (int)$_SESSION['pending_user_id'];
    $pCheck = $conn->prepare("SELECT id, full_name, university, role, account_status FROM users WHERE id = ?");
    $pCheck->bind_param("i", $pid);
    $pCheck->execute();
    $pRow = $pCheck->get_result()->fetch_assoc();

    if ($pRow) {
        if ($pRow['account_status'] === 'approved') {
            unset($_SESSION['pending_user_id']);
            $_SESSION['user_id'] = (int)$pRow['id'];
            $_SESSION['full_name'] = $pRow['full_name'];
            $_SESSION['university'] = $pRow['university'];
            $_SESSION['role'] = $pRow['role'];
            header("Location: " . (in_array($pRow['role'], ['super_admin', 'uni_admin'], true) ? 'admin.php' : 'index.php'));
            exit;
        }
        $pendingUser = $pRow;
    } else {
        unset($_SESSION['pending_user_id']);
    }
}

$studentDataJson = "null";

if ($isLoggedIn) {
    if ($isSuperAdminPreview) {
        $studentDataJson = json_encode([
            'name' => $_SESSION['full_name'] ?? 'المسؤول العام',
            'university' => $_SESSION['university'] ?? 'الجامعة الهاشمية',
            'unlockedLevel' => 3,
            'evalStatus' => 'studying',
            'viewingLevel' => null,
            'completedTasks' => [],
            'evalSubmittedForLevel' => (object)[],
            'isPreview' => true
        ], JSON_UNESCAPED_UNICODE);
    } else {
        $uid = (int)$_SESSION['user_id'];
        $uStmt = $conn->prepare("SELECT full_name, university, unlocked_level, eval_status, account_status, is_frozen, role FROM users WHERE id = ?");
        $uStmt->bind_param("i", $uid);
        $uStmt->execute();
        $uRow = $uStmt->get_result()->fetch_assoc();

        if (!$uRow || $uRow['account_status'] !== 'approved') {
            session_destroy();
            header("Location: index.php");
            exit;
        }

        if ((int)($uRow['is_frozen'] ?? 0) === 1 && ($uRow['role'] ?? '') !== 'super_admin') {
            ?>
            <!DOCTYPE html>
            <html lang="ar" dir="rtl">
            <head>
              <meta charset="UTF-8" />
              <meta name="viewport" content="width=device-width, initial-scale=1.0" />
              <title>الحساب مجمّد — كتلة العهد الطلابي</title>
              <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@600;700;800&display=swap" rel="stylesheet">
              <style>
                * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Cairo', sans-serif; }
                body { background: #070908; color: #f8fafc; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
                .freeze-box { max-width: 440px; width: 100%; background: rgba(14, 19, 17, 0.94); border: 1px solid rgba(220, 38, 38, 0.45); border-radius: 18px; padding: 30px 24px; text-align: center; }
                .freeze-box h2 { color: #f87171; font-size: 1.25rem; margin-bottom: 16px; }
                .freeze-box a { display: inline-block; background: #dc2626; color: #fff; text-decoration: none; padding: 10px 20px; border-radius: 10px; font-weight: 700; font-size: 0.9rem; }
              </style>
            </head>
            <body>
              <div class="freeze-box">
                <h2>تم تجميدك من قبل مسؤول جامعتك</h2>
                <a href="logout.php">تسجيل الخروج</a>
              </div>
            </body>
            </html>
            <?php
            exit;
        }

        $pStmt = $conn->prepare("SELECT task_id FROM user_progress WHERE user_id = ?");
        $pStmt->bind_param("i", $uid);
        $pStmt->execute();
        $pRes = $pStmt->get_result();
        $completedTasks = [];
        while ($r = $pRes->fetch_assoc()) {
            $completedTasks[] = $r['task_id'];
        }

        $evalSubmitted = [];
        if ($uRow['eval_status'] === 'pending') {
            $evalSubmitted[(int)$uRow['unlocked_level']] = true;
        }

        $studentDataJson = json_encode([
            'name' => $uRow['full_name'],
            'university' => $uRow['university'],
            'unlockedLevel' => (int)$uRow['unlocked_level'],
            'evalStatus' => $uRow['eval_status'],
            'viewingLevel' => null,
            'completedTasks' => $completedTasks,
            'evalSubmittedForLevel' => (object)$evalSubmitted,
            'isPreview' => false
        ], JSON_UNESCAPED_UNICODE);
    }
}

$authError = $_SESSION['auth_error'] ?? '';
$authSuccess = $_SESSION['auth_success'] ?? '';
$resetEmail = $_SESSION['reset_email'] ?? '';
$initialMode = $_GET['mode'] ?? 'login';
unset($_SESSION['auth_error'], $_SESSION['auth_success']);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>كتلة العهد الطلابي — البرنامج الثقافي</title>
  <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
  <style>
    :root {
      --bg: #070908;
      --card: rgba(14, 19, 17, 0.88);
      --card-inner: rgba(20, 27, 24, 0.92);
      --green: #16a34a;
      --green-soft: rgba(22, 163, 74, 0.16);
      --green-text: #4ade80;
      --red: #dc2626;
      --red-soft: rgba(220, 38, 38, 0.16);
      --red-text: #f87171;
      --text: #f8fafc;
      --muted: #9caea4;
      --line: rgba(255, 255, 255, 0.08);
    }

    * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Cairo', sans-serif; }

    body {
      background-color: var(--bg);
      background-image:
        radial-gradient(circle at 85% 12%, rgba(220, 38, 38, 0.12), transparent 38%),
        radial-gradient(circle at 15% 88%, rgba(22, 163, 74, 0.12), transparent 40%);
      color: var(--text);
      min-height: 100vh;
      padding: 20px 15px 60px;
      position: relative;
      overflow-x: hidden;
    }

    .bg-watermark {
      position: fixed;
      top: 52%; left: 50%;
      transform: translate(-50%, -50%);
      width: min(600px, 90vw);
      height: min(600px, 90vw);
      background-image: url('images/alahed-logo.jpeg');
      background-size: contain;
      background-repeat: no-repeat;
      background-position: center;
      opacity: 0.21;
      mix-blend-mode: lighten;
      pointer-events: none;
      z-index: 0;
    }

    .container { max-width: 980px; margin: 0 auto; position: relative; z-index: 1; }
    .gate-wrapper { max-width: 470px; margin: 24px auto; }

    .gate-card {
      background: var(--card);
      backdrop-filter: blur(14px);
      border: 1px solid var(--line);
      border-radius: 22px;
      padding: 28px 24px;
      box-shadow: 0 18px 45px -15px rgba(220, 38, 38, 0.24), 0 18px 45px -15px rgba(22, 163, 74, 0.24);
      position: relative;
      overflow: hidden;
    }

    .gate-card::before {
      content: "";
      position: absolute;
      top: 0; right: 0; left: 0;
      height: 3px;
      background: linear-gradient(90deg, var(--green), var(--red));
    }

    .gate-head { text-align: center; margin-bottom: 20px; }
    .gate-head img { width: 78px; height: 78px; object-fit: contain; mix-blend-mode: lighten; margin-bottom: 8px; }
    .gate-head h1 { font-size: 1.35rem; font-weight: 800; }
    .gate-head p { font-size: 0.86rem; color: var(--muted); margin-top: 4px; }

    .auth-tabs {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 8px;
      background: rgba(0, 0, 0, 0.35);
      padding: 5px;
      border-radius: 12px;
      margin-bottom: 18px;
    }

    .auth-tab-btn {
      padding: 9px;
      border: none;
      border-radius: 9px;
      background: transparent;
      color: var(--muted);
      font-weight: 700;
      font-size: 0.88rem;
      cursor: pointer;
    }

    .auth-tab-btn.active {
      background: linear-gradient(135deg, rgba(220, 38, 38, 0.28), rgba(22, 163, 74, 0.28));
      color: var(--text);
    }

    .form-group { margin-bottom: 13px; }
    .form-group label { display: block; font-size: 0.84rem; color: var(--muted); margin-bottom: 5px; font-weight: 600; }
    .form-group input, .form-group select {
      width: 100%;
      padding: 11px 14px;
      border-radius: 11px;
      border: 1px solid var(--line);
      background: #0d1310;
      color: var(--text);
      font-size: 0.92rem;
      outline: none;
    }

    .forgot-link-row {
      display: flex;
      justify-content: flex-end;
      margin: -4px 0 14px;
    }

    .text-link {
      background: none;
      border: none;
      color: var(--green-text);
      font-size: 0.83rem;
      font-weight: 700;
      cursor: pointer;
      text-decoration: underline;
    }

    .info-note {
      background: rgba(255, 255, 255, 0.04);
      border: 1px solid var(--line);
      border-radius: 10px;
      padding: 10px 12px;
      font-size: 0.84rem;
      color: var(--muted);
      margin-bottom: 14px;
      line-height: 1.6;
    }

    .alert-box { padding: 11px 14px; border-radius: 11px; font-size: 0.85rem; margin-bottom: 15px; line-height: 1.6; }
    .alert-err { background: var(--red-soft); border: 1px solid rgba(220, 38, 38, 0.4); color: var(--red-text); }
    .alert-ok { background: var(--green-soft); border: 1px solid rgba(22, 163, 74, 0.4); color: var(--green-text); }

    .pending-box {
      text-align: center;
      padding: 12px 6px 4px;
    }
    .spinner-ring {
      width: 44px;
      height: 44px;
      border: 4px solid rgba(22, 163, 74, 0.2);
      border-top-color: var(--green-text);
      border-radius: 50%;
      margin: 0 auto 14px;
      animation: spin 1s linear infinite;
    }
    @keyframes spin { to { transform: rotate(360deg); } }

    .navbar {
      background: var(--card);
      backdrop-filter: blur(12px);
      border: 1px solid var(--line);
      border-radius: 18px;
      padding: 14px 22px;
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      gap: 14px;
      margin-bottom: 20px;
    }

    .nav-brand { display: flex; align-items: center; gap: 12px; cursor: pointer; }
    .nav-logo { width: 50px; height: 50px; object-fit: contain; mix-blend-mode: lighten; }
    .nav-title h1 { font-size: 1.15rem; font-weight: 800; }
    .nav-title span { font-size: 0.8rem; color: var(--green-text); font-weight: 600; }

    .nav-actions { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
    .uni-badge { background: var(--green-soft); color: var(--green-text); border: 1px solid rgba(22, 163, 74, 0.3); padding: 5px 12px; border-radius: 999px; font-size: 0.8rem; font-weight: 700; }
    .student-pill { background: rgba(255, 255, 255, 0.04); border: 1px solid var(--line); padding: 6px 14px; border-radius: 999px; font-size: 0.84rem; color: var(--muted); }
    .student-pill strong { color: var(--text); }
    .btn-logout { background: var(--red-soft); color: var(--red-text); border: 1px solid rgba(220, 38, 38, 0.35); padding: 7px 14px; border-radius: 10px; text-decoration: none; font-size: 0.84rem; font-weight: 700; }

    .glass-panel {
      background: var(--card);
      backdrop-filter: blur(12px);
      border: 1px solid var(--line);
      border-radius: 20px;
      padding: 24px;
      margin-bottom: 22px;
      position: relative;
      overflow: hidden;
    }

    .glass-panel::before {
      content: "";
      position: absolute;
      top: 0; right: 0; left: 0;
      height: 2px;
      background: linear-gradient(90deg, var(--green), transparent 45%, transparent 55%, var(--red));
    }

    .hero-head { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 14px; }
    .hero-head h2 { font-size: 1.28rem; font-weight: 800; }
    .hero-badge { font-size: 0.8rem; font-weight: 700; padding: 4px 12px; border-radius: 999px; background: var(--green-soft); color: var(--green-text); }

    .hero-texts { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 18px; color: var(--muted); font-size: 0.9rem; line-height: 1.8; }
    .hero-texts strong { display: block; margin-bottom: 4px; font-size: 0.95rem; }
    .t-red { color: var(--red-text); }
    .t-green { color: var(--green-text); }

    .stats-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; flex-wrap: wrap; gap: 8px; }
    .rank-tag { background: linear-gradient(135deg, rgba(220, 38, 38, 0.18), rgba(22, 163, 74, 0.18)); border: 1px solid var(--line); padding: 4px 14px; border-radius: 999px; font-size: 0.82rem; font-weight: 700; }

    .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(175px, 1fr)); gap: 12px; margin-bottom: 16px; }
    .stat-item { background: var(--card-inner); border: 1px solid var(--line); border-radius: 14px; padding: 14px 16px; }
    .stat-label { font-size: 0.8rem; color: var(--muted); margin-bottom: 4px; }
    .stat-value { font-size: 1.32rem; font-weight: 800; }
    .stat-value.green { color: var(--green-text); }
    .stat-value.red { color: var(--red-text); }

    .progress-track { width: 100%; height: 10px; background: rgba(0, 0, 0, 0.55); border-radius: 999px; overflow: hidden; margin: 10px 0 8px; }
    .progress-fill { height: 100%; background: linear-gradient(90deg, var(--red), var(--green)); width: 0%; border-radius: 999px; transition: width 0.45s ease; }
    .progress-caption { font-size: 0.85rem; color: var(--muted); display: flex; justify-content: space-between; flex-wrap: wrap; gap: 6px; }

    .section-heading { font-size: 1.1rem; font-weight: 800; margin-bottom: 14px; }
    .levels-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; }

    .level-card { background: var(--card); backdrop-filter: blur(12px); border: 1px solid var(--line); border-radius: 18px; padding: 22px; display: flex; flex-direction: column; justify-content: space-between; gap: 16px; cursor: pointer; transition: 0.22s; }
    .level-card.unlocked:hover { transform: translateY(-4px); border-color: rgba(22, 163, 74, 0.45); }
    .level-card.locked { opacity: 0.6; cursor: not-allowed; }
    .level-card-top { display: flex; justify-content: space-between; align-items: center; }
    .level-num { font-size: 0.8rem; font-weight: 700; color: var(--red-text); }

    .pill { font-size: 0.76rem; padding: 3px 10px; border-radius: 999px; font-weight: 700; }
    .pill-open { background: var(--red-soft); color: var(--red-text); }
    .pill-done { background: var(--green-soft); color: var(--green-text); }
    .pill-lock { background: rgba(255, 255, 255, 0.06); color: var(--muted); }

    .level-card h3 { font-size: 1.14rem; margin: 6px 0; }
    .level-card p { font-size: 0.88rem; color: var(--muted); line-height: 1.65; }
    .card-enter-btn { width: 100%; padding: 10px; border-radius: 11px; border: 1px solid var(--line); background: rgba(255, 255, 255, 0.04); color: var(--text); font-weight: 700; font-size: 0.88rem; text-align: center; }
    .level-card.unlocked:hover .card-enter-btn { background: linear-gradient(90deg, var(--red), var(--green)); border-color: transparent; }

    .back-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; }
    .btn-back { background: var(--card); color: var(--text); border: 1px solid var(--line); padding: 9px 18px; border-radius: 12px; font-weight: 700; font-size: 0.88rem; cursor: pointer; }
    .goals-list { margin-top: 12px; padding-right: 20px; font-size: 0.9rem; line-height: 1.85; }
    .goals-list li::marker { color: var(--red-text); }

    .task-card { background: var(--card-inner); border: 1px solid var(--line); border-radius: 16px; padding: 22px; margin-top: 12px; }
    .task-tag { display: inline-block; font-size: 0.78rem; font-weight: 700; padding: 3px 11px; border-radius: 999px; background: var(--green-soft); color: var(--green-text); margin-bottom: 10px; }
    .task-card h3 { font-size: 1.16rem; margin-bottom: 8px; }
    .task-card p { color: var(--muted); font-size: 0.92rem; line-height: 1.7; margin-bottom: 18px; }

    .pdf-frame-wrap { margin-bottom: 18px; border-radius: 12px; overflow: hidden; border: 1px solid var(--line); }
    .pdf-frame-wrap iframe { width: 100%; height: 450px; border: none; display: block; }

    .actions-row { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; }
    .btn { padding: 11px 20px; border-radius: 11px; border: none; font-weight: 700; font-size: 0.9rem; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; transition: 0.2s; }
    .btn-red { background: var(--red); color: #fff; }
    .btn-green { background: var(--green); color: #fff; }
    .btn-green:disabled { opacity: 0.4; cursor: not-allowed; filter: grayscale(0.4); }
    .link-hint { font-size: 0.84rem; color: var(--muted); margin-top: 10px; line-height: 1.6; }

    .eval-box { text-align: center; padding: 26px 18px; border-radius: 16px; background: radial-gradient(circle at top, rgba(220, 38, 38, 0.12), rgba(22, 163, 74, 0.08)); border: 1px solid rgba(255, 255, 255, 0.1); }
    .eval-box h3 { font-size: 1.2rem; color: var(--green-text); margin-bottom: 10px; }
    .eval-box p { font-size: 0.95rem; line-height: 1.8; margin-bottom: 18px; color: var(--text); }

    .bottom-progress-note { margin-top: 14px; padding-top: 12px; border-top: 1px solid var(--line); font-size: 0.86rem; color: var(--muted); line-height: 1.7; }
    .bottom-progress-note strong { color: var(--red-text); }

    .review-header { display: flex; justify-content: space-between; align-items: center; cursor: pointer; }
    .review-list { margin-top: 14px; display: flex; flex-direction: column; gap: 10px; }
    .review-item { background: var(--card-inner); padding: 11px 16px; border-radius: 11px; border: 1px solid var(--line); display: flex; justify-content: space-between; align-items: center; font-size: 0.88rem; }
    .review-item a { color: var(--green-text); text-decoration: none; font-weight: 700; }

    .corner-back-admin {
      position: fixed;
      bottom: 18px;
      left: 18px;
      z-index: 20;
      background: rgba(14, 19, 17, 0.95);
      color: var(--text);
      border: 1px solid rgba(255, 255, 255, 0.16);
      padding: 8px 13px;
      border-radius: 11px;
      text-decoration: none;
      font-size: 0.8rem;
      font-weight: 700;
      box-shadow: 0 8px 24px rgba(0, 0, 0, 0.45);
    }
    .corner-back-admin:hover { border-color: var(--green-text); color: var(--green-text); }
  </style>
</head>
<body>

  <div class="bg-watermark"></div>

  <div class="container">
    <?php if (!$isLoggedIn): ?>
      <div class="gate-wrapper">
        <div class="gate-card">
          <div class="gate-head">
            <img src="images/alahed-logo.jpeg" alt="شعار كتلة العهد الطلابي" />
            <h1>كتلة العهد الطلابي</h1>
            <p>بوابة البرنامج الثقافي — الدخول مخصص للأعضاء المعتمدين</p>
          </div>

          <?php if ($pendingUser): ?>
            <div class="pending-box" id="pendingWaitBox">
              <div class="spinner-ring"></div>
              <h3 style="color: var(--green-text); font-size: 1.15rem; margin-bottom: 8px;">طلبك قيد المراجعة الآن ⏳</h3>
              <p style="font-size: 0.9rem; color: var(--text); line-height: 1.75; margin-bottom: 12px;">
                مرحباً <strong><?= htmlspecialchars($pendingUser['full_name']) ?></strong>، تم إرسال طلب انضمامك إلى مسؤول اللجنة الثقافية في <strong>(<?= htmlspecialchars($pendingUser['university']) ?>)</strong>.
              </p>
              <div class="info-note" id="pendingLiveStatus" style="margin-bottom: 16px;">
                لا داعي لإعادة تسجيل الدخول؛ <strong>بمجرد موافقة الإدارة سيتم إدخالك إلى البرنامج تلقائياً في هذه الصفحة</strong>.
              </div>
              <a href="index.php?cancel_pending=1" class="text-link">العودة إلى شاشة تسجيل الدخول</a>
            </div>

            <script>
              setInterval(() => {
                fetch('index.php?check_approval=1')
                  .then(res => res.json())
                  .then(data => {
                    if (data.status === 'approved') {
                      document.getElementById('pendingWaitBox').innerHTML = `
                        <h3 style="color: var(--green-text); font-size: 1.25rem; margin-bottom: 8px;">تم قبول طلبك بنجاح 🎉</h3>
                        <p style="font-size: 0.92rem; color: var(--text);">جارٍ إدخالك إلى البرنامج الثقافي الآن...</p>
                      `;
                      setTimeout(() => { window.location.href = data.redirect; }, 900);
                    } else if (data.status === 'deleted') {
                      window.location.href = 'index.php';
                    }
                  })
                  .catch(() => {});
              }, 3000);
            </script>

          <?php else: ?>
            <?php if ($authError): ?>
              <div class="alert-box alert-err"><?= htmlspecialchars($authError) ?></div>
            <?php endif; ?>
            <?php if ($authSuccess): ?>
              <div class="alert-box alert-ok"><?= htmlspecialchars($authSuccess) ?></div>
            <?php endif; ?>

            <div class="auth-tabs" id="mainAuthTabs">
              <button type="button" class="auth-tab-btn active" id="tabLoginBtn" onclick="switchAuthTab('login')">تسجيل الدخول</button>
              <button type="button" class="auth-tab-btn" id="tabRegBtn" onclick="switchAuthTab('register')">طلب حساب جديد</button>
            </div>

            <form action="auth.php" method="POST" id="loginFormBox">
              <input type="hidden" name="action" value="login" />
              <div class="form-group">
                <label>اختر جامعتك</label>
                <select name="university" required>
                  <option value="" disabled selected>-- اختر الجامعة --</option>
                  <?php foreach ($universities as $uni): ?>
                    <option value="<?= htmlspecialchars($uni) ?>"><?= htmlspecialchars($uni) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="form-group">
                <label>الاسم الرباعي أو رقم الهاتف</label>
                <input type="text" name="login_id" placeholder="أدخل الاسم الرباعي أو رقم الهاتف (07XXXXXXXX)" required />
              </div>
              <div class="form-group">
                <label>كلمة السر</label>
                <input type="password" name="password" placeholder="••••••••" required />
              </div>
              <div class="forgot-link-row">
                <button type="button" class="text-link" onclick="switchAuthTab('forgot')">نسيت كلمة السر؟</button>
              </div>
              <button type="submit" class="btn btn-red" style="width: 100%; justify-content: center;">دخول إلى البرنامج</button>
            </form>

            <form action="auth.php" method="POST" id="registerFormBox" style="display: none;">
              <input type="hidden" name="action" value="register" />
              <div class="form-group">
                <label>الاسم الرباعي</label>
                <input type="text" name="full_name" placeholder="اكتب اسمك الرباعي" required />
              </div>
              <div class="form-group">
                <label>اختر جامعتك</label>
                <select name="university" required>
                  <option value="" disabled selected>-- اختر الجامعة --</option>
                  <?php foreach ($universities as $uni): ?>
                    <option value="<?= htmlspecialchars($uni) ?>"><?= htmlspecialchars($uni) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="form-group">
                <label>رقم الهاتف (10 أرقام تبدأ بـ 07 — اكتب 8 أرقام بعد 07)</label>
                <input
                  type="tel"
                  name="phone"
                  placeholder="07XXXXXXXX"
                  pattern="07[0-9]{8}"
                  minlength="10"
                  maxlength="10"
                  title="يجب أن يبدأ الرقم بـ 07 ويتكون من 10 أرقام بالضبط"
                  oninput="this.value = this.value.replace(/\D/g, '').slice(0, 10)"
                  required
                />
              </div>
              <div class="form-group">
                <label>البريد الإلكتروني (لاستعادة كلمة السر)</label>
                <input type="email" name="email" placeholder="example@gmail.com" required />
              </div>
              <div class="form-group">
                <label>كلمة السر</label>
                <input type="password" name="password" placeholder="اختر كلمة سر لحسابك" required />
              </div>
              <button type="submit" class="btn btn-green" style="width: 100%; justify-content: center;">إرسال طلب الانضمام</button>
            </form>

            <form action="auth.php" method="POST" id="forgotFormBox" style="display: none;">
              <input type="hidden" name="action" value="forgot_password" />
              <div class="info-note">
                أدخل بريدك الإلكتروني المسجل في الحساب، <strong>وسيصلك رمز التحقق على الإيميل</strong> لإعادة تعيين كلمة السر.
              </div>
              <div class="form-group">
                <label>البريد الإلكتروني المسجل</label>
                <input type="email" name="email" placeholder="example@gmail.com" required />
              </div>
              <button type="submit" class="btn btn-green" style="width: 100%; justify-content: center; margin-bottom: 10px;">إرسال رمز التحقق</button>
              <div style="text-align: center;">
                <button type="button" class="text-link" onclick="switchAuthTab('login')">العودة إلى تسجيل الدخول</button>
              </div>
            </form>

            <form action="auth.php" method="POST" id="resetFormBox" style="display: none;">
              <input type="hidden" name="action" value="reset_password" />
              <div class="form-group">
                <label>البريد الإلكتروني</label>
                <input type="email" name="email" value="<?= htmlspecialchars($resetEmail) ?>" placeholder="example@gmail.com" required />
              </div>
              <div class="form-group">
                <label>رمز التحقق (المكوّن من 6 أرقام)</label>
                <input type="text" name="reset_code" placeholder="أدخل الرمز الذي وصلك على الإيميل" required />
              </div>
              <div class="form-group">
                <label>كلمة السر الجديدة</label>
                <input type="password" name="new_password" placeholder="أدخل كلمة السر الجديدة" required />
              </div>
              <button type="submit" class="btn btn-red" style="width: 100%; justify-content: center; margin-bottom: 10px;">حفظ كلمة السر الجديدة</button>
              <div style="text-align: center;">
                <button type="button" class="text-link" onclick="switchAuthTab('login')">العودة إلى تسجيل الدخول</button>
              </div>
            </form>

            <script>
              function switchAuthTab(mode) {
                document.getElementById('loginFormBox').style.display = mode === 'login' ? 'block' : 'none';
                document.getElementById('registerFormBox').style.display = mode === 'register' ? 'block' : 'none';
                document.getElementById('forgotFormBox').style.display = mode === 'forgot' ? 'block' : 'none';
                document.getElementById('resetFormBox').style.display = mode === 'reset' ? 'block' : 'none';

                document.getElementById('tabLoginBtn').classList.toggle('active', mode === 'login');
                document.getElementById('tabRegBtn').classList.toggle('active', mode === 'register');
              }

              switchAuthTab("<?= htmlspecialchars($initialMode) ?>");
            </script>
          <?php endif; ?>
        </div>
      </div>

    <?php else: ?>
      <nav class="navbar">
        <div class="nav-brand" onclick="goHome()">
          <img src="images/alahed-logo.jpeg" alt="شعار كتلة العهد الطلابي" class="nav-logo" />
          <div class="nav-title">
            <h1>كتلة العهد الطلابي</h1>
            <span>اللجنة الثقافية — البرنامج الثقافي</span>
          </div>
        </div>

        <div class="nav-actions">
          <span class="uni-badge" id="studentUniDisplay"></span>
          <div class="student-pill">مرحباً، <strong id="studentNameDisplay"></strong></div>
          <a href="logout.php" class="btn-logout">خروج</a>
        </div>
      </nav>

      <div id="homeView">
        <section class="glass-panel">
          <div class="hero-head">
            <h2>البوابة الثقافية لكتلة العهد الطلابي</h2>
            <span class="hero-badge">الوعي • الهوية • المسؤولية الطلابية</span>
          </div>
          <div class="hero-texts">
            <div>
              <strong class="t-red">عن كتلة العهد الطلابي</strong>
              إطارٌ طلابيٌّ جامعيٌّ فاعل يستند إلى الثوابت الوطنية والقومية والإسلامية، يعمل على خدمة الطلبة والدفاع عن حقوقهم الأكاديمية، وبناء جيلٍ واعٍ ومثقفٍ يضع القضية الفلسطينية في صدارة اهتمامه بوصفها البوصلة والهوية.
            </div>
            <div>
              <strong class="t-green">رسالة المنصة والبرنامج الثقافي</strong>
              مسارٌ ثقافيٌّ متدرج أعدّته اللجنة الثقافية لتأصيل الرواية التاريخية الصحيحة حول القضية الفلسطينية بدءاً من جذور الصراع والنكبة، مروراً بمحطات الثورة والنضال، وصولاً إلى بلورة دور الطالب ووعيه في واقعنا المعاصر.
            </div>
          </div>
        </section>

        <section class="glass-panel">
          <div class="stats-header">
            <h3>📊 إحصائيات إنجازك في البرنامج</h3>
            <span class="rank-tag" id="studentRankBadge">الرتبة: بداية المسار 🌱</span>
          </div>

          <div class="stats-grid">
            <div class="stat-item">
              <div class="stat-label">الإنجاز الكلي في البرنامج</div>
              <div class="stat-value green" id="statOverallPercent">0%</div>
            </div>
            <div class="stat-item">
              <div class="stat-label">المواد المنجزة</div>
              <div class="stat-value" id="statCompletedTasks">0 / 19</div>
            </div>
            <div class="stat-item">
              <div class="stat-label">المواد المتبقية</div>
              <div class="stat-value red" id="statRemainingTasks">19</div>
            </div>
            <div class="stat-item">
              <div class="stat-label">المستوى المفتوح حالياً</div>
              <div class="stat-value" id="statCurrentLevel">المستوى 1</div>
            </div>
          </div>

          <div class="progress-track">
            <div class="progress-fill" id="overallProgressFill"></div>
          </div>
          <div class="progress-caption">
            <span id="overallHintText">ابدأ بالدخول إلى المستوى الأول لاستكمال محاضراته ومواده.</span>
            <span id="overallFractionText">0% مكتمل</span>
          </div>
        </section>

        <h3 class="section-heading">مسارات البرنامج الثقافي (اختر المستوى للدخول إلى محاضراته)</h3>
        <div class="levels-grid" id="homeLevelsGrid"></div>
      </div>

      <div id="levelView" style="display: none;">
        <div class="back-bar">
          <button class="btn-back" onclick="goHome()">→ العودة إلى القائمة الرئيسية للمستويات</button>
          <span class="pill pill-open" id="levelPageBadge">المستوى الأول</span>
        </div>

        <section class="glass-panel" id="levelDetailsPanel"></section>
        <section class="glass-panel" id="levelWorkspacePanel"></section>

        <section class="glass-panel">
          <div class="review-header" onclick="toggleReview()">
            <h3>📚 المواد التي أنجزتها في هذا المستوى (للمراجعة) — <span id="completedCount">0</span></h3>
            <span id="reviewToggleIcon">▼</span>
          </div>
          <div class="review-list" id="reviewList" style="display: none;"></div>
        </section>

        <section class="glass-panel">
          <div class="stats-header">
            <h3 id="lvlProgTitle">تقدمك في هذا المستوى</h3>
            <span class="pill pill-done" id="lvlProgPercent">0%</span>
          </div>
          <div class="progress-track">
            <div class="progress-fill" id="lvlProgFill"></div>
          </div>
          <div class="progress-caption">
            <span id="lvlProgStats">أنجزت 0 من 0</span>
            <span id="lvlProgRemaining">متبقي 0</span>
          </div>
          <div class="bottom-progress-note">
            <strong>تنويه هام:</strong> يجب إنجاز جميع محاضرات ومواد هذا المستوى (100%)؛ وبعد إتمامها سيتواصل معك <strong>مسؤول اللجنة الثقافية في جامعتك</strong> للتقييم، ولا يُفتح المستوى التالي إلا بعد اعتماد تقييمك من الإدارة.
          </div>
        </section>
      </div>

      <?php if ($isSuperAdminPreview): ?>
        <a href="admin.php" class="corner-back-admin">← لوحة الإدارة</a>
      <?php endif; ?>

      <script>
        let studentState = <?= $studentDataJson ?>;
        const LEVEL3_PDF_FILE = "level3-reading.pdf";
        const openedLinkTasks = new Set();

        const programData = {
          1: {
            shortTitle: "المستوى الأول",
            cardDesc: "مدخل القضية الفلسطينية: الحركة الصهيونية، وعد بلفور، قرار التقسيم، والنكبة 1948.",
            fullTitle: "المستوى الأول — المجموعة الأولى",
            summary: "الحركة الصهيونية، وعد بلفور، الثورة والإضراب، قرار التقسيم، النكبة 1948 (تاريخ البداية: السبت 27-6 | تاريخ النهاية وموعد التقييم: الجمعة 3-7).",
            goals: [
              "هل كل اليهود صهاينة؟",
              "الدعم الغربي (دور الانتداب الإنجليزي)",
              "هل كان من الممكن تطبيق قرار التقسيم؟ لماذا؟",
              "كيف ترد على ادعاء أن الفلسطينيين باعوا أرضهم؟"
            ],
            tasks: [
              { id: "1-1", type: "محاضرة مرئية", title: "دبلوم دراسات اللاجئين — تاريخ فلسطين (المحاضرة الأولى)", desc: "شاهد المحاضرة الأولى بتركيز ثم اضغط على زر إتمام المهمة للانتقال للمادة التالية.", url: "https://www.youtube.com/watch?v=iTTHNh_BSxM" },
              { id: "1-2", type: "محاضرة مرئية", title: "دبلوم دراسات اللاجئين — تاريخ فلسطين (المحاضرة الثانية)", desc: "تابع المحاضرة الثانية وأكّد إنجازها للانتقال إلى المقالات المقروءة.", url: "https://www.youtube.com/watch?v=5zuNgbqH6eQ" },
              { id: "1-3", type: "مقال مقروء", title: "مقال الجزيرة: رحلة إقامة الدولة", desc: "اقرأ المقال كاملاً في الرابط المرفق، وعند الانتهاء اضغط تم الإنجاز.", url: "https://2cm.es/1lfqT" },
              { id: "1-4", type: "مقال مقروء", title: "مقال الجزيرة: هل باع الفلسطينيون أرضهم؟", desc: "اقرأ المقال للإجابة عن هذا الادعاء التاريخي، وبعد إنهائه يكتمل المستوى الأول.", url: "https://2cm.es/1glT7" }
            ]
          },
          2: {
            shortTitle: "المستوى الثاني",
            cardDesc: "سلسلة (حكاية ثورة): حقبة تاريخية مهمة في مسيرة النضال والثورة الفلسطينية.",
            fullTitle: "المستوى الثاني — المجموعة الثانية (سلسلة حكاية ثورة)",
            summary: "سلسلة (حكاية ثورة) التي تتضمن فترة زمنية وحقبة تاريخية مهمة في تاريخ النضال الفلسطيني.",
            goals: [
              "متابعة محطات النضال والثورة في السلسلة بالترتيب المحدد",
              "إتمام حلقات السلسلة كاملة قبل التقييم"
            ],
            tasks: [
              { id: "2-1", type: "حكاية ثورة", title: "الكفاح المسلح", desc: "شاهد حلقة الكفاح المسلح ثم اضغط تم الإنجاز.", url: "https://youtu.be/zUqBrWYhQEI" },
              { id: "2-2", type: "حكاية ثورة", title: "الكرامة", desc: "شاهد حلقة الكرامة ثم اضغط تم الإنجاز.", url: "https://youtu.be/mOXCJvQg0iE" },
              { id: "2-3", type: "حكاية ثورة", title: "هانوي العرب", desc: "شاهد حلقة هانوي العرب ثم اضغط تم الإنجاز.", url: "https://youtu.be/SDFFGaKehxU" },
              { id: "2-4", type: "حكاية ثورة", title: "أيلول الأسود", desc: "شاهد حلقة أيلول الأسود ثم اضغط تم الإنجاز.", url: "https://youtu.be/sEnHHNVv1aM" },
              { id: "2-5", type: "حكاية ثورة", title: "البندقية وغصن الزيتون", desc: "شاهد حلقة البندقية وغصن الزيتون ثم اضغط تم الإنجاز.", url: "https://youtu.be/OoENKpfgCyE" },
              { id: "2-6", type: "حكاية ثورة", title: "في بلاد الأرز", desc: "شاهد حلقة في بلاد الأرز ثم اضغط تم الإنجاز.", url: "https://youtu.be/ZpP2l_Q6CdQ" },
              { id: "2-7", type: "حكاية ثورة", title: "هبت رياح الجنة", desc: "شاهد حلقة هبت رياح الجنة ثم اضغط تم الإنجاز.", url: "https://youtu.be/kek3I1Jzb6Q" },
              { id: "2-8", type: "حكاية ثورة", title: "الدم المستباح", desc: "شاهد حلقة الدم المستباح ثم اضغط تم الإنجاز.", url: "https://youtu.be/FY3YXNjqGz8" },
              { id: "2-9", type: "حكاية ثورة", title: "المنفى مجدداً", desc: "شاهد حلقة المنفى مجدداً ثم اضغط تم الإنجاز.", url: "https://youtu.be/o9AFvcH4ONM" },
              { id: "2-10", type: "حكاية ثورة", title: "الانتفاضة", desc: "شاهد حلقة الانتفاضة ثم اضغط تم الإنجاز.", url: "https://youtu.be/fQpNgj5gpgI" },
              { id: "2-11", type: "حكاية ثورة", title: "سراب الدولة أم بذورها", desc: "شاهد الحلقة الختامية للسلسلة لإتمام المستوى الثاني.", url: "https://youtu.be/DIhGpilLgV4" }
            ]
          },
          3: {
            shortTitle: "المستوى الثالث",
            cardDesc: "محاضرات ومادة مقروءة (PDF) تجيب على أسئلة الحياة اليومية ودورنا كطلاب في المرحلة الراهنة.",
            fullTitle: "المستوى الثالث — الوعي ودور الطالب",
            summary: "مجموعة من المحاضرات ومادة مقروءة، تعالج وتجيب على عدة أسئلة تواجهنا خلال الحياة اليومية وأسئلة تجيب على دورنا كطلاب خلال الفترة التي نعيشها.",
            goals: [
              "قراءة المادة المقروءة (PDF) ومشاهدة المحاضرات الثلاث بتسلسل واضح",
              "تحديد دورنا الواعي والعملي كطلاب خلال الفترة التي نعيشها"
            ],
            tasks: [
              { id: "3-1", type: "مادة مقروءة PDF", title: "المادة المقروءة للمستوى الثالث (ملف PDF)", desc: "اقرأ ملف الـ PDF المرفق ضمن مجلد alahed مباشرة هنا أو افتحه في نافذة جديدة، ثم اضغط تم الإنجاز.", url: LEVEL3_PDF_FILE, isPdf: true },
              { id: "3-2", type: "محاضرة مرئية", title: "المحاضرة الأولى — المستوى الثالث", desc: "شاهد المحاضرة الأولى للمستوى الثالث ثم اضغط تم الإنجاز.", url: "https://youtube.com/watch?v=INUKb-mPiK4&si=1onDY0W-SKZDzu2Q" },
              { id: "3-3", type: "محاضرة مرئية", title: "المحاضرة الثانية — المستوى الثالث", desc: "شاهد المحاضرة الثانية للمستوى الثالث ثم اضغط تم الإنجاز.", url: "https://youtube.com/watch?v=T9Ht2ivcFW4&si=njxIU7iocjavn1Jw" },
              { id: "3-4", type: "محاضرة مرئية", title: "المحاضرة الثالثة — المستوى الثالث", desc: "شاهد المحاضرة الثالثة للمستوى الثالث لإتمام البرنامج.", url: "https://youtube.com/watch?v=fsOfAY4WR3o&si=JzWw0ru_KJtcx3ux" }
            ]
          }
        };

        function getEffectiveCompletedTasks() {
          const set = new Set(studentState.completedTasks || []);
          if (!studentState.isPreview) {
            if (studentState.unlockedLevel >= 2) {
              programData[1].tasks.forEach(t => set.add(t.id));
            }
            if (studentState.unlockedLevel >= 3) {
              programData[2].tasks.forEach(t => set.add(t.id));
            }
          }
          return Array.from(set);
        }

        function unlockCompleteButton(taskId) {
          openedLinkTasks.add(taskId);
          const btn = document.getElementById(`doneBtn_${taskId}`);
          const hint = document.getElementById(`linkHint_${taskId}`);
          if (btn) {
            btn.disabled = false;
          }
          if (hint) {
            hint.textContent = "تم فتح المادة ✓ يمكنك الآن الضغط على زر (تم الإنجاز) للانتقال للتالي.";
            hint.style.color = "var(--green-text)";
          }
        }

        function renderAll() {
          document.getElementById("studentNameDisplay").textContent = studentState.name;
          document.getElementById("studentUniDisplay").textContent = studentState.university;

          if (studentState.viewingLevel === null) {
            document.getElementById("homeView").style.display = "block";
            document.getElementById("levelView").style.display = "none";
            renderHomeStats();
            renderHomeLevelCards();
          } else {
            document.getElementById("homeView").style.display = "none";
            document.getElementById("levelView").style.display = "block";
            renderSingleLevelPage(studentState.viewingLevel);
          }
        }

        function renderHomeStats() {
          const effectiveTasks = getEffectiveCompletedTasks();
          const total = programData[1].tasks.length + programData[2].tasks.length + programData[3].tasks.length;
          const done = effectiveTasks.length;
          const remaining = total - done;
          const overallPercent = Math.round((done / total) * 100);

          document.getElementById("statOverallPercent").textContent = `${overallPercent}%`;
          document.getElementById("statCompletedTasks").textContent = `${done} / ${total}`;
          document.getElementById("statRemainingTasks").textContent = remaining;
          document.getElementById("statCurrentLevel").textContent = `المستوى ${studentState.unlockedLevel}`;
          document.getElementById("overallProgressFill").style.width = `${overallPercent}%`;
          document.getElementById("overallFractionText").textContent = `${overallPercent}% مكتمل`;

          let rank = "بداية المسار 🌱";
          if (overallPercent >= 100) rank = "سفير الوعي الثقافي 🏅";
          else if (overallPercent >= 60) rank = "متقدم في الوعي 🧭";
          else if (overallPercent >= 20) rank = "باحث مثابر 📖";
          document.getElementById("studentRankBadge").textContent = `الرتبة: ${rank}`;

          document.getElementById("overallHintText").textContent =
            done === 0
              ? "ابدأ بالدخول إلى المستوى الأول لاستكمال محاضراته ومواده."
              : `أنجزت ${done} مادة حتى الآن (شاملة المستويات المعتمدة مسبقاً)، ويتبقى لك ${remaining} مادة لإتمام البرنامج كاملاً.`;
        }

        function renderHomeLevelCards() {
          const effectiveTasks = getEffectiveCompletedTasks();
          const grid = document.getElementById("homeLevelsGrid");
          grid.innerHTML = [1, 2, 3].map(lvl => {
            const data = programData[lvl];
            const isLocked = lvl > studentState.unlockedLevel;
            const isPreCompleted = !studentState.isPreview && lvl < studentState.unlockedLevel;
            const isCompleted = isPreCompleted || (!studentState.isPreview && lvl === 3 && studentState.evalStatus === 'completed_all');
            const doneInLvl = isPreCompleted ? data.tasks.length : data.tasks.filter(t => effectiveTasks.includes(t.id)).length;
            const totalInLvl = data.tasks.length;
            const lvlPercent = Math.round((doneInLvl / totalInLvl) * 100);

            let cardClass = isLocked ? "level-card locked" : "level-card unlocked";
            let pillHtml = isLocked
              ? `<span class="pill pill-lock">مقفل 🔒</span>`
              : (isPreCompleted
                  ? `<span class="pill pill-done">منجز ومعتمد مسبقاً ✓</span>`
                  : (isCompleted ? `<span class="pill pill-done">مكتمل ومعتمد ✓</span>` : `<span class="pill pill-open">متاح الآن</span>`));
            let btnText = isLocked
              ? "يُفتح بعد اعتماد المستوى السابق"
              : (isPreCompleted ? `مراجعة مواد ${data.shortTitle} ←` : `الدخول إلى ${data.shortTitle} ←`);

            return `
              <div class="${cardClass}" onclick="enterLevel(${lvl})">
                <div>
                  <div class="level-card-top">
                    <span class="level-num">المرحلة 0${lvl} • ${totalInLvl} مواد</span>
                    ${pillHtml}
                  </div>
                  <h3>${data.shortTitle}</h3>
                  <p>${data.cardDesc}</p>
                </div>
                <div>
                  <div class="progress-track" style="height: 7px;">
                    <div class="progress-fill" style="width: ${lvlPercent}%;"></div>
                  </div>
                  <div class="progress-caption" style="margin-bottom: 12px;">
                    <span>${isPreCompleted ? 'مُقدّم ومعتمد مسبقاً' : 'الإنجاز'}: ${doneInLvl}/${totalInLvl}</span>
                    <span>${lvlPercent}%</span>
                  </div>
                  <div class="card-enter-btn">${btnText}</div>
                </div>
              </div>
            `;
          }).join("");
        }

        function renderSingleLevelPage(lvl) {
          const effectiveTasks = getEffectiveCompletedTasks();
          const levelObj = programData[lvl];
          document.getElementById("levelPageBadge").textContent = levelObj.shortTitle;

          const goalsHtml = levelObj.goals.map(g => `<li>${g}</li>`).join("");
          document.getElementById("levelDetailsPanel").innerHTML = `
            <div class="hero-head">
              <h2>${levelObj.fullTitle}</h2>
              <span class="hero-badge">${levelObj.tasks.length} مواد تعليمية</span>
            </div>
            <p style="color: var(--muted); font-size: 0.92rem; line-height: 1.75;">${levelObj.summary}</p>
            <div style="margin-top: 14px;">
              <strong style="color: var(--green-text); font-size: 0.94rem;">الغاية والهدف:</strong>
              <ul class="goals-list">${goalsHtml}</ul>
            </div>
          `;

          const totalTasks = levelObj.tasks.length;
          const doneInLevel = levelObj.tasks.filter(t => effectiveTasks.includes(t.id));
          const remainingCount = totalTasks - doneInLevel.length;
          const percent = Math.round((doneInLevel.length / totalTasks) * 100);
          const nextTask = levelObj.tasks.find(t => !effectiveTasks.includes(t.id));
          const workspace = document.getElementById("levelWorkspacePanel");

          if (nextTask) {
            const pdfViewerHtml = nextTask.isPdf ? `<div class="pdf-frame-wrap"><iframe src="${nextTask.url}"></iframe></div>` : "";
            const isOpened = openedLinkTasks.has(nextTask.id);
            workspace.innerHTML = `
              <div style="font-size: 0.85rem; color: var(--red-text); font-weight: 700;">المادة الحالية (${doneInLevel.length + 1} من ${totalTasks})</div>
              <div class="task-card">
                <span class="task-tag">${nextTask.type}</span>
                <h3>${nextTask.title}</h3>
                <p>${nextTask.desc}</p>
                ${pdfViewerHtml}
                <div class="actions-row">
                  <a href="${nextTask.url}" target="_blank" rel="noopener noreferrer" class="btn btn-red" onclick="unlockCompleteButton('${nextTask.id}')">${nextTask.isPdf ? 'فتح ملف PDF في نافذة جديدة ↗' : 'فتح المحاضرة / المقال ↗'}</a>
                  <button id="doneBtn_${nextTask.id}" class="btn btn-green" ${isOpened ? '' : 'disabled'} onclick="markTaskDone('${nextTask.id}')">تم الإنجاز ✓ (انتقل للتالي)</button>
                </div>
                <div id="linkHint_${nextTask.id}" class="link-hint" style="${isOpened ? 'color: var(--green-text);' : ''}">
                  ${isOpened ? 'تم فتح المادة ✓ يمكنك الآن الضغط على زر (تم الإنجاز) للانتقال للتالي.' : 'يجب مشاهدة المحاضرة أو المقال حتى يتم إحراز تقدم أو حتى يظهر ويتفعل زر تم الإنجاز.'}
                </div>
              </div>
            `;
          } else {
            const alreadySubmitted = studentState.evalSubmittedForLevel[lvl];
            const nextLevelUnlocked = !studentState.isPreview && (studentState.unlockedLevel > lvl || (lvl === 3 && studentState.evalStatus === 'completed_all'));

            if (nextLevelUnlocked) {
              workspace.innerHTML = `
                <div class="eval-box">
                  <h3>تم اعتماد ${levelObj.shortTitle} بنجاح 🎉</h3>
                  <p>أتممت جميع المواد والتقييم (أو تم اعتماده مسبقاً من اللجنة الثقافية)، ويمكنك متابعة المستويات المفتوحة أو مراجعة مواد هذا المستوى من الأسفل.</p>
                  <button class="btn btn-green" onclick="goHome()">الانتقال إلى المستويات ←</button>
                </div>
              `;
            } else if (alreadySubmitted) {
              workspace.innerHTML = `
                <div class="eval-box">
                  <h3>تم إشعار الإدارة بإتمامك ${levelObj.shortTitle} ✅</h3>
                  <p>سوف يتواصل معك <strong>مسؤول اللجنة الثقافية في (${studentState.university})</strong> للتقييم، وبعدها سيتم فتح المستوى التالي لك مباشرة.</p>
                  <button class="btn btn-green" onclick="goHome()">العودة إلى الرئيسية ←</button>
                </div>
              `;
            } else {
              workspace.innerHTML = `
                <div class="eval-box">
                  <h3>أتممت جميع مواد ${levelObj.shortTitle} بنجاح 🎯</h3>
                  <p>اضغط على الزر أدناه لإعلام الإدارة بإتمامك المستوى؛ <strong>وسوف يتواصل معك مسؤول اللجنة الثقافية في (${studentState.university}) للتقييم</strong>.</p>
                  <div class="actions-row" style="justify-content: center;">
                    <button class="btn btn-green" onclick="confirmEvalSubmitted(${lvl})">تأكيد إتمام المستوى وطلب التقييم ✓</button>
                  </div>
                </div>
              `;
            }
          }

          document.getElementById("completedCount").textContent = doneInLevel.length;
          const listEl = document.getElementById("reviewList");
          listEl.innerHTML = doneInLevel.length === 0
            ? `<p style="color: var(--muted); font-size: 0.88rem;">لم تُنهِ أي مادة في هذا المستوى بعد.</p>`
            : doneInLevel.map(t => `<div class="review-item"><span>✅ ${t.title}</span><a href="${t.url}" target="_blank">مراجعة ↗</a></div>`).join("");

          document.getElementById("lvlProgTitle").textContent = `نسبة تقدمك في ${levelObj.shortTitle}`;
          document.getElementById("lvlProgPercent").textContent = `${percent}%`;
          document.getElementById("lvlProgFill").style.width = `${percent}%`;
          document.getElementById("lvlProgStats").textContent = `أنجزت ${doneInLevel.length} من ${totalTasks} مواد`;
          document.getElementById("lvlProgRemaining").textContent = remainingCount === 0 ? "اكتملت المواد ومعتمدة" : `متبقي لك ${remainingCount} مواد لإتمام المستوى`;
        }

        function enterLevel(lvl) {
          if (lvl > studentState.unlockedLevel) {
            alert("هذا المستوى مقفل حالياً، ولا يُفتح إلا بعد إنهاء المستوى السابق واعتماد تقييمك.");
            return;
          }
          studentState.viewingLevel = lvl;
          window.scrollTo({ top: 0, behavior: "smooth" });
          renderAll();
        }

        function goHome() {
          studentState.viewingLevel = null;
          window.scrollTo({ top: 0, behavior: "smooth" });
          renderAll();
        }

        function markTaskDone(taskId) {
          if (!openedLinkTasks.has(taskId)) {
            alert("يرجى مشاهدة المحاضرة أو المقال أولاً قبل تأكيد الإنجاز.");
            return;
          }
          if (!studentState.completedTasks.includes(taskId)) {
            studentState.completedTasks.push(taskId);
            if (!studentState.isPreview) {
              fetch('api_actions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'mark_task_done', task_id: taskId })
              });
            }
            renderAll();
          }
        }

        function confirmEvalSubmitted(lvl) {
          studentState.evalSubmittedForLevel[lvl] = true;
          if (!studentState.isPreview) {
            fetch('api_actions.php', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({ action: 'submit_eval' })
            });
          }
          renderAll();
        }

        function toggleReview() {
          const list = document.getElementById("reviewList");
          const icon = document.getElementById("reviewToggleIcon");
          const isHidden = list.style.display === "none";
          list.style.display = isHidden ? "flex" : "none";
          icon.textContent = isHidden ? "▲" : "▼";
        }

        <?php if (!$isSuperAdminPreview): ?>
        setInterval(() => {
          fetch('index.php?check_freeze=1')
            .then(r => r.json())
            .then(d => { if (d.frozen) location.reload(); })
            .catch(() => {});
        }, 3000);
        <?php endif; ?>

        renderAll();
      </script>
    <?php endif; ?>
  </div>
</body>
</html>