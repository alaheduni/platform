<?php
require 'db.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
    $data = $_POST;
}

$action = $data['action'] ?? '';
$uid = (int)$_SESSION['user_id'];
$role = $_SESSION['role'] ?? 'student';
$adminUni = $_SESSION['university'] ?? '';

$chkFrozen = $conn->prepare("SELECT is_frozen FROM users WHERE id = ? LIMIT 1");
$chkFrozen->bind_param("i", $uid);
$chkFrozen->execute();
$frozenRow = $chkFrozen->get_result()->fetch_assoc();
$isSelfFrozen = ((int)($frozenRow['is_frozen'] ?? 0)) === 1 && $role !== 'super_admin';

function syncPreviousTasksForLevel(mysqli $conn, int $targetUserId, int $level): void {
    $lvl1Tasks = ['1-1', '1-2', '1-3', '1-4'];
    $lvl2Tasks = ['2-1', '2-2', '2-3', '2-4', '2-5', '2-6', '2-7', '2-8', '2-9', '2-10', '2-11'];

    $tasksToInsert = [];
    if ($level >= 2) {
        $tasksToInsert = array_merge($tasksToInsert, $lvl1Tasks);
    }
    if ($level >= 3) {
        $tasksToInsert = array_merge($tasksToInsert, $lvl2Tasks);
    }

    if (!empty($tasksToInsert)) {
        $stmt = $conn->prepare("INSERT IGNORE INTO user_progress (user_id, task_id) VALUES (?, ?)");
        foreach ($tasksToInsert as $tid) {
            $stmt->bind_param("is", $targetUserId, $tid);
            $stmt->execute();
        }
    }
}

if ($action === 'mark_task_done') {
    if ($isSelfFrozen) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'تم تجميدك من قبل مسؤول جامعتك']);
        exit;
    }
    $task_id = trim($data['task_id'] ?? '');
    if ($task_id !== '') {
        $stmt = $conn->prepare("INSERT IGNORE INTO user_progress (user_id, task_id) VALUES (?, ?)");
        $stmt->bind_param("is", $uid, $task_id);
        $stmt->execute();
    }
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'submit_eval') {
    if ($isSelfFrozen) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'تم تجميدك من قبل مسؤول جامعتك']);
        exit;
    }
    $now = date('Y-m-d H:i');
    $stmt = $conn->prepare("UPDATE users SET eval_status = 'pending', submitted_at = ? WHERE id = ? AND eval_status = 'studying'");
    $stmt->bind_param("si", $now, $uid);
    $stmt->execute();
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'approve_account' && in_array($role, ['super_admin', 'uni_admin'], true)) {
    $target_id = (int)($data['target_id'] ?? 0);
    $start_level = (int)($data['start_level'] ?? 1);
    if (!in_array($start_level, [1, 2, 3], true)) {
        $start_level = 1;
    }

    if ($target_id > 0) {
        if ($role === 'super_admin') {
            $stmt = $conn->prepare("UPDATE users SET account_status = 'approved', unlocked_level = ?, eval_status = 'studying', submitted_at = '-' WHERE id = ?");
            $stmt->bind_param("ii", $start_level, $target_id);
        } else {
            $stmt = $conn->prepare("UPDATE users SET account_status = 'approved', unlocked_level = ?, eval_status = 'studying', submitted_at = '-' WHERE id = ? AND university = ? AND role = 'student'");
            $stmt->bind_param("iis", $start_level, $target_id, $adminUni);
        }
        $stmt->execute();

        if ($stmt->affected_rows > 0 || $start_level > 1) {
            syncPreviousTasksForLevel($conn, $target_id, $start_level);
        }
    }
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'set_student_level' && in_array($role, ['super_admin', 'uni_admin'], true)) {
    $target_id = (int)($data['target_id'] ?? 0);
    $target_level = (int)($data['target_level'] ?? 1);
    if ($target_id > 0 && in_array($target_level, [1, 2, 3], true)) {
        if ($role === 'super_admin') {
            $stmt = $conn->prepare("UPDATE users SET unlocked_level = ?, eval_status = 'studying', submitted_at = '-' WHERE id = ? AND role = 'student'");
            $stmt->bind_param("ii", $target_level, $target_id);
        } else {
            $stmt = $conn->prepare("UPDATE users SET unlocked_level = ?, eval_status = 'studying', submitted_at = '-' WHERE id = ? AND university = ? AND role = 'student'");
            $stmt->bind_param("iis", $target_level, $target_id, $adminUni);
        }
        $stmt->execute();

        syncPreviousTasksForLevel($conn, $target_id, $target_level);
    }
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'approve_level' && in_array($role, ['super_admin', 'uni_admin'], true)) {
    $target_id = (int)($data['target_id'] ?? 0);
    if ($target_id > 0) {
        if ($role === 'super_admin') {
            $q = $conn->prepare("SELECT unlocked_level FROM users WHERE id = ? AND role = 'student'");
            $q->bind_param("i", $target_id);
        } else {
            $q = $conn->prepare("SELECT unlocked_level FROM users WHERE id = ? AND university = ? AND role = 'student'");
            $q->bind_param("is", $target_id, $adminUni);
        }
        $q->execute();
        $row = $q->get_result()->fetch_assoc();

        if ($row) {
            $cur = (int)$row['unlocked_level'];
            if ($cur < 3) {
                $next = $cur + 1;
                $upd = $conn->prepare("UPDATE users SET unlocked_level = ?, eval_status = 'studying', submitted_at = '-' WHERE id = ?");
                $upd->bind_param("ii", $next, $target_id);
                $upd->execute();
                syncPreviousTasksForLevel($conn, $target_id, $next);
            } else {
                $upd = $conn->prepare("UPDATE users SET eval_status = 'completed_all' WHERE id = ?");
                $upd->bind_param("i", $target_id);
                $upd->execute();
            }
        }
    }
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'toggle_freeze_user' && in_array($role, ['super_admin', 'uni_admin'], true)) {
    $target_id = (int)($data['target_id'] ?? 0);
    $freeze_state = ((int)($data['is_frozen'] ?? 0)) === 1 ? 1 : 0;

    if ($target_id > 0 && $target_id !== $uid) {
        if ($role === 'super_admin') {
            $stmt = $conn->prepare("UPDATE users SET is_frozen = ? WHERE id = ? AND role != 'super_admin'");
            $stmt->bind_param("ii", $freeze_state, $target_id);
        } else {
            $stmt = $conn->prepare("UPDATE users SET is_frozen = ? WHERE id = ? AND university = ? AND role = 'student'");
            $stmt->bind_param("iis", $freeze_state, $target_id, $adminUni);
        }
        $stmt->execute();
    }
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'toggle_freeze_group' && in_array($role, ['super_admin', 'uni_admin'], true)) {
    $target_uni = trim($data['university'] ?? '');
    $target_level = trim((string)($data['level'] ?? 'all'));
    $freeze_state = ((int)($data['is_frozen'] ?? 0)) === 1 ? 1 : 0;

    if ($role === 'uni_admin') {
        $target_uni = $adminUni;
    }

    if ($target_uni !== '' && $target_uni !== 'all') {
        if (in_array($target_level, ['1', '2', '3'], true)) {
            $lvlInt = (int)$target_level;
            $stmt = $conn->prepare("UPDATE users SET is_frozen = ? WHERE university = ? AND unlocked_level = ? AND role = 'student' AND account_status = 'approved'");
            $stmt->bind_param("isi", $freeze_state, $target_uni, $lvlInt);
        } else {
            $stmt = $conn->prepare("UPDATE users SET is_frozen = ? WHERE university = ? AND role = 'student' AND account_status = 'approved'");
            $stmt->bind_param("is", $freeze_state, $target_uni);
        }
        $stmt->execute();
    }
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'toggle_uni_admin' && $role === 'super_admin') {
    $target_id = (int)($data['target_id'] ?? 0);
    if ($target_id > 0 && $target_id !== $uid) {
        $q = $conn->prepare("SELECT role FROM users WHERE id = ?");
        $q->bind_param("i", $target_id);
        $q->execute();
        $row = $q->get_result()->fetch_assoc();

        if ($row) {
            $new_role = ($row['role'] === 'uni_admin') ? 'student' : 'uni_admin';
            $upd = $conn->prepare("UPDATE users SET role = ?, account_status = 'approved' WHERE id = ?");
            $upd->bind_param("si", $new_role, $target_id);
            $upd->execute();
        }
    }
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'toggle_super_admin' && $role === 'super_admin') {
    $target_id = (int)($data['target_id'] ?? 0);
    if ($target_id > 0 && $target_id !== $uid) {
        $q = $conn->prepare("SELECT role FROM users WHERE id = ?");
        $q->bind_param("i", $target_id);
        $q->execute();
        $row = $q->get_result()->fetch_assoc();

        if ($row) {
            $new_role = ($row['role'] === 'super_admin') ? 'student' : 'super_admin';
            $upd = $conn->prepare("UPDATE users SET role = ?, account_status = 'approved' WHERE id = ?");
            $upd->bind_param("si", $new_role, $target_id);
            $upd->execute();
        }
    }
    echo json_encode(['ok' => true]);
    exit;
}

echo json_encode(['ok' => false, 'error' => 'Invalid action']);
exit;
?>