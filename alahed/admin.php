<?php
require 'db.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['super_admin', 'uni_admin'], true)) {
    header("Location: index.php");
    exit;
}

$role = $_SESSION['role'];
$adminName = $_SESSION['full_name'];
$adminUni = $_SESSION['university'];

if ($role === 'super_admin') {
    $sql = "SELECT u.id, u.full_name, u.phone, u.email, u.university, u.role, u.account_status, u.is_frozen, u.unlocked_level, u.eval_status, u.submitted_at,
            (SELECT COUNT(*) FROM user_progress p WHERE p.user_id = u.id) AS done_count
            FROM users u WHERE u.role != 'super_admin' ORDER BY u.account_status ASC, u.id DESC";
    $stmt = $conn->prepare($sql);
} else {
    $sql = "SELECT u.id, u.full_name, u.phone, u.email, u.university, u.role, u.account_status, u.is_frozen, u.unlocked_level, u.eval_status, u.submitted_at,
            (SELECT COUNT(*) FROM user_progress p WHERE p.user_id = u.id) AS done_count
            FROM users u WHERE u.university = ? AND u.role = 'student' ORDER BY u.account_status ASC, u.id DESC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $adminUni);
}

$stmt->execute();
$result = $stmt->get_result();
$students = [];
while ($row = $result->fetch_assoc()) {
    $students[] = $row;
}

$studentsJson = json_encode($students, JSON_UNESCAPED_UNICODE);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>لوحة الإدارة — كتلة العهد الطلابي</title>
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
      --blue: #2563eb;
      --blue-soft: rgba(37, 99, 235, 0.16);
      --blue-text: #60a5fa;
      --amber: #f59e0b;
      --amber-soft: rgba(245, 158, 11, 0.16);
      --amber-text: #fbbf24;
      --text: #f8fafc;
      --muted: #9caea4;
      --line: rgba(255, 255, 255, 0.08);
    }

    * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Cairo', sans-serif; }

    body {
      background-color: var(--bg);
      background-image:
        radial-gradient(circle at 85% 12%, rgba(220, 38, 38, 0.11), transparent 38%),
        radial-gradient(circle at 15% 88%, rgba(22, 163, 74, 0.11), transparent 40%);
      color: var(--text);
      min-height: 100vh;
      padding: 18px 15px 60px;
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
      opacity: 0.18;
      mix-blend-mode: lighten;
      pointer-events: none;
      z-index: 0;
    }

    .container { max-width: 1200px; margin: 0 auto; position: relative; z-index: 1; }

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

    .nav-brand { display: flex; align-items: center; gap: 12px; }
    .nav-logo { width: 50px; height: 50px; object-fit: contain; mix-blend-mode: lighten; }
    .nav-title h1 { font-size: 1.15rem; font-weight: 800; }
    .nav-title span { font-size: 0.8rem; color: var(--red-text); font-weight: 700; }

    .nav-actions { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
    .role-badge { background: var(--red-soft); color: var(--red-text); border: 1px solid rgba(220, 38, 38, 0.35); padding: 6px 14px; border-radius: 999px; font-size: 0.82rem; font-weight: 700; }
    .btn-outline { background: rgba(255, 255, 255, 0.04); color: var(--text); border: 1px solid var(--line); padding: 7px 14px; border-radius: 10px; text-decoration: none; font-size: 0.84rem; font-weight: 700; }

    .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-bottom: 20px; }
    .stat-box { background: var(--card); backdrop-filter: blur(12px); border: 1px solid var(--line); border-radius: 16px; padding: 16px 18px; }
    .stat-label { font-size: 0.8rem; color: var(--muted); margin-bottom: 4px; }
    .stat-num { font-size: 1.45rem; font-weight: 800; }
    .c-amber { color: var(--amber-text); }
    .c-green { color: var(--green-text); }
    .c-red { color: var(--red-text); }

    .glass-panel { background: var(--card); backdrop-filter: blur(12px); border: 1px solid var(--line); border-radius: 20px; padding: 22px; }

    .toolbar { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 18px; }
    .search-input, .filter-select { padding: 10px 14px; border-radius: 12px; border: 1px solid var(--line); background: #0d1310; color: var(--text); font-size: 0.86rem; outline: none; }
    .search-input { flex: 1; min-width: 170px; max-width: 300px; }

    .bulk-freeze-btn {
      background: var(--blue);
      color: #fff;
      border: none;
      padding: 10px 14px;
      border-radius: 12px;
      font-weight: 700;
      font-size: 0.83rem;
      cursor: pointer;
      white-space: nowrap;
    }
    .bulk-unfreeze-btn {
      background: var(--green);
      color: #fff;
      border: none;
      padding: 10px 14px;
      border-radius: 12px;
      font-weight: 700;
      font-size: 0.83rem;
      cursor: pointer;
      white-space: nowrap;
    }

    .table-wrap { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; min-width: 960px; }
    th { text-align: right; padding: 13px 14px; font-size: 0.83rem; color: var(--muted); border-bottom: 1px solid var(--line); }
    td { padding: 14px; font-size: 0.88rem; border-bottom: 1px solid var(--line); vertical-align: middle; }

    .badge { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 0.76rem; font-weight: 700; }
    .b-pending { background: var(--amber-soft); color: var(--amber-text); }
    .b-unapproved { background: var(--red-soft); color: var(--red-text); }
    .b-done { background: var(--green-soft); color: var(--green-text); }
    .b-frozen { background: var(--blue-soft); color: var(--blue-text); }
    .b-muted { background: rgba(255,255,255,0.06); color: var(--muted); }

    .action-btn { border: none; padding: 7px 12px; border-radius: 9px; font-weight: 700; font-size: 0.8rem; cursor: pointer; margin-left: 6px; margin-bottom: 4px; }
    .btn-green { background: var(--green); color: #fff; }
    .btn-red { background: var(--red); color: #fff; }
    .btn-blue { background: var(--blue); color: #fff; }
    .btn-role { background: rgba(255, 255, 255, 0.08); color: var(--text); border: 1px solid var(--line); }
    .btn-super { background: rgba(245, 158, 11, 0.16); color: var(--amber-text); border: 1px solid rgba(245, 158, 11, 0.35); }

    .inline-select {
      padding: 6px 9px;
      border-radius: 9px;
      border: 1px solid var(--line);
      background: #0d1310;
      color: var(--text);
      font-size: 0.8rem;
      font-weight: 700;
      margin-left: 6px;
      margin-bottom: 4px;
      outline: none;
    }

    .corner-program-btn {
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
    .corner-program-btn:hover { border-color: var(--green-text); color: var(--green-text); }
  </style>
</head>
<body>

  <div class="bg-watermark"></div>

  <div class="container">
    <nav class="navbar">
      <div class="nav-brand">
        <img src="images/alahed-logo.jpeg" alt="شعار كتلة العهد الطلابي" class="nav-logo" />
        <div class="nav-title">
          <h1>لوحة إدارة البرنامج الثقافي</h1>
          <span>
            <?= $role === 'super_admin' ? 'صلاحية المسؤول العام (جميع الجامعات)' : 'صلاحية مسؤول جامعة: ' . htmlspecialchars($adminUni) ?>
          </span>
        </div>
      </div>
      <div class="nav-actions">
        <span class="role-badge"><?= htmlspecialchars($adminName) ?></span>
        <a href="logout.php" class="btn-outline">تسجيل الخروج</a>
      </div>
    </nav>

    <div class="stats-grid">
      <div class="stat-box">
        <div class="stat-label">إجمالي المسجلين</div>
        <div class="stat-num" id="stTotal">0</div>
      </div>
      <div class="stat-box">
        <div class="stat-label">طلبات انضمام جديدة (تنتظر الموافقة)</div>
        <div class="stat-num c-red" id="stNewAccounts">0</div>
      </div>
      <div class="stat-box">
        <div class="stat-label">بانتظار مراجعة التقييم ⏳</div>
        <div class="stat-num c-amber" id="stPendingEval">0</div>
      </div>
      <div class="stat-box">
        <div class="stat-label">أتمّوا البرنامج كاملاً</div>
        <div class="stat-num c-green" id="stGraduated">0</div>
      </div>
    </div>

    <div class="glass-panel">
      <div class="toolbar">
        <input type="text" id="searchInput" class="search-input" placeholder="ابحث بالاسم الرباعي أو رقم الهاتف..." oninput="renderTable()" />
        <span id="groupFreezeContainer" style="display: none; gap: 6px; align-items: center;"></span>

        <?php if ($role === 'super_admin'): ?>
          <select id="uniFilter" class="filter-select" onchange="renderTable()">
            <option value="all">جميع الجامعات (5)</option>
            <option value="الجامعة الهاشمية">الجامعة الهاشمية</option>
            <option value="جامعة الزرقاء الخاصة">جامعة الزرقاء الخاصة</option>
            <option value="جامعة الزيتونة الأردنية">جامعة الزيتونة الأردنية</option>
            <option value="جامعة البلقاء التطبيقية (البوليتكنك)">جامعة البلقاء التطبيقية (البوليتكنك)</option>
            <option value="جامعة آل البيت">جامعة آل البيت</option>
          </select>
        <?php endif; ?>

        <select id="levelFilter" class="filter-select" onchange="renderTable()">
          <option value="all">جميع المستويات</option>
          <option value="1">المستوى الأول</option>
          <option value="2">المستوى الثاني</option>
          <option value="3">المستوى الثالث</option>
        </select>

        <select id="statusFilter" class="filter-select" onchange="renderTable()">
          <option value="all">كل الحالات</option>
          <option value="unapproved">طلبات الحسابات الجديدة</option>
          <option value="pending_eval">بانتظار التقييم ⏳</option>
          <option value="completed_all">أتمّوا البرنامج كاملاً</option>
          <option value="frozen">الحسابات المجمّدة</option>
        </select>
      </div>

      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>بيانات الطالب والتواصل</th>
              <th>الجامعة</th>
              <th>الصفة</th>
              <th>حالة الحساب والمستوى</th>
              <th>الإجراءات الإدارية</th>
            </tr>
          </thead>
          <tbody id="tableBody"></tbody>
        </table>
      </div>
    </div>
  </div>

  <?php if ($role === 'super_admin'): ?>
    <a href="index.php?preview=1" class="corner-program-btn">صفحة البرنامج الثقافي ↗</a>
  <?php endif; ?>

  <script>
    const currentAdminRole = "<?= $role ?>";
    const currentAdminUni = <?= json_encode($adminUni, JSON_UNESCAPED_UNICODE) ?>;
    let usersList = <?= $studentsJson ?>;

    function renderAll() {
      document.getElementById("stTotal").textContent = usersList.length;
      document.getElementById("stNewAccounts").textContent = usersList.filter(u => u.account_status === 'pending').length;
      document.getElementById("stPendingEval").textContent = usersList.filter(u => u.eval_status === 'pending').length;
      document.getElementById("stGraduated").textContent = usersList.filter(u => u.eval_status === 'completed_all').length;
      renderTable();
    }

    function updateGroupFreezeControls(selectedUni, selectedLevel) {
      const box = document.getElementById("groupFreezeContainer");
      const targetUni = currentAdminRole === 'super_admin' ? selectedUni : currentAdminUni;

      if (!targetUni || targetUni === "all") {
        box.style.display = "none";
        box.innerHTML = "";
        return;
      }

      const targetStudents = usersList.filter(u => {
        if (u.account_status !== 'approved' || u.role !== 'student') return false;
        if (u.university !== targetUni) return false;
        if (selectedLevel !== "all" && String(u.unlocked_level) !== selectedLevel) return false;
        return true;
      });

      const hasFrozen = targetStudents.some(u => Number(u.is_frozen || 0) === 1);
      const levelText = selectedLevel === "all" ? "الجامعة" : `المستوى ${selectedLevel}`;

      box.style.display = "inline-flex";
      box.innerHTML = `
        <button type="button" class="bulk-freeze-btn" onclick="runGroupFreeze('${targetUni}', '${selectedLevel}', 1)">تجميد ${levelText}</button>
        ${hasFrozen ? `<button type="button" class="bulk-unfreeze-btn" onclick="runGroupFreeze('${targetUni}', '${selectedLevel}', 0)">فك تجميد ${levelText}</button>` : ''}
      `;
    }

    function renderTable() {
      const q = document.getElementById("searchInput").value.trim().toLowerCase();
      const uniEl = document.getElementById("uniFilter");
      const selectedUni = uniEl ? uniEl.value : "all";
      const selectedLevel = document.getElementById("levelFilter").value;
      const selectedStatus = document.getElementById("statusFilter").value;
      const tbody = document.getElementById("tableBody");

      updateGroupFreezeControls(selectedUni, selectedLevel);

      const filtered = usersList.filter(u => {
        const isFrozen = Number(u.is_frozen || 0) === 1;
        if (q && !u.full_name.toLowerCase().includes(q) && !(u.phone || '').includes(q)) return false;
        if (selectedUni !== "all" && u.university !== selectedUni) return false;
        if (selectedLevel !== "all" && String(u.unlocked_level) !== selectedLevel) return false;
        if (selectedStatus === "unapproved" && u.account_status !== "pending") return false;
        if (selectedStatus === "pending_eval" && u.eval_status !== "pending") return false;
        if (selectedStatus === "completed_all" && u.eval_status !== "completed_all") return false;
        if (selectedStatus === "frozen" && !isFrozen) return false;
        return true;
      });

      if (filtered.length === 0) {
        tbody.innerHTML = `<tr><td colspan="5" style="text-align:center; color:var(--muted); padding:24px;">لا توجد بيانات مطابقة حالياً.</td></tr>`;
        return;
      }

      tbody.innerHTML = filtered.map(u => {
        const isPendingAcc = u.account_status === 'pending';
        const isFrozen = Number(u.is_frozen || 0) === 1;
        const roleLabel = u.role === 'uni_admin'
          ? `<span class="badge b-done">مسؤول جامعة ⭐</span>`
          : `<span class="badge b-muted">طالب</span>`;

        let statusHtml = "";
        if (isPendingAcc) {
          statusHtml = `<span class="badge b-unapproved">حساب جديد — بانتظار الموافقة</span>`;
        } else if (u.eval_status === 'pending') {
          statusHtml = `<span class="badge b-pending">المستوى ${u.unlocked_level} — أرسل التقييم ⏳</span>`;
        } else if (u.eval_status === 'completed_all') {
          statusHtml = `<span class="badge b-done">أتمّ البرنامج كاملاً ✓</span>`;
        } else {
          statusHtml = `<span class="badge b-muted">المستوى ${u.unlocked_level} (أنجز ${u.done_count} مواد)</span>`;
        }

        if (isFrozen) {
          statusHtml += ` <span class="badge b-frozen">مجمّد</span>`;
        }

        let actionsHtml = "";
        if (isPendingAcc) {
          actionsHtml += `
            <select id="startLvl_${u.id}" class="inline-select" title="اختر المستوى الذي يبدأ منه الطالب">
              <option value="1">يبدأ من المستوى 1</option>
              <option value="2">يبدأ من المستوى 2</option>
              <option value="3">يبدأ من المستوى 3</option>
            </select>
            <button class="action-btn btn-red" onclick="approveWithLevel(${u.id})">موافقة وتفعيل ✓</button>
          `;
        } else if (u.role === 'student') {
          if (u.eval_status === 'pending') {
            actionsHtml += `<button class="action-btn btn-green" onclick="runAction('approve_level', ${u.id})">اعتماد وفتح المستوى ${Number(u.unlocked_level) + 1} ✅</button>`;
          }
          actionsHtml += `
            <select class="inline-select" onchange="changeStudentLevel(${u.id}, this.value)" title="تحديد مستوى الطالب يدوياً">
              <option value="" disabled selected>تحديد المستوى...</option>
              <option value="1" ${Number(u.unlocked_level) === 1 ? 'disabled' : ''}>المستوى 1</option>
              <option value="2" ${Number(u.unlocked_level) === 2 ? 'disabled' : ''}>المستوى 2</option>
              <option value="3" ${Number(u.unlocked_level) === 3 ? 'disabled' : ''}>المستوى 3</option>
            </select>
          `;
        }

        if (currentAdminRole === 'super_admin') {
          const toggleUniText = u.role === 'uni_admin' ? 'إلغاء مسؤول الجامعة' : 'تعيين كمسؤول عن جامعته';
          actionsHtml += `<button class="action-btn btn-role" onclick="runAction('toggle_uni_admin', ${u.id})">${toggleUniText}</button>`;

          const toggleSuperText = u.role === 'super_admin' ? 'إلغاء مسؤول عام' : 'تعيين كمسؤول عام';
          actionsHtml += `<button class="action-btn btn-super" onclick="runAction('toggle_super_admin', ${u.id})">${toggleSuperText}</button>`;
        }

        if (!isPendingAcc && (currentAdminRole === 'super_admin' || u.role === 'student')) {
          if (isFrozen) {
            actionsHtml += `<button class="action-btn btn-green" onclick="toggleFreeze(${u.id}, 0)">فك التجميد</button>`;
          } else {
            actionsHtml += `<button class="action-btn btn-blue" onclick="toggleFreeze(${u.id}, 1)">تجميد</button>`;
          }
        }

        return `
          <tr>
            <td>
              <strong>${u.full_name}</strong><br>
              <small style="color:var(--muted)">هاتف: ${u.phone || '-'}</small><br>
              <small style="color:var(--green-text)">${u.email || '-'}</small>
            </td>
            <td>${u.university}</td>
            <td>${roleLabel}</td>
            <td>${statusHtml}</td>
            <td>${actionsHtml}</td>
          </tr>
        `;
      }).join("");
    }

    function approveWithLevel(targetId) {
      const sel = document.getElementById(`startLvl_${targetId}`);
      const startLevel = sel ? Number(sel.value) : 1;
      fetch('api_actions.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'approve_account', target_id: targetId, start_level: startLevel })
      }).then(() => location.reload());
    }

    function changeStudentLevel(targetId, levelVal) {
      if (!levelVal) return;
      if (!confirm(`هل تريد ضبط مستوى هذا الطالب على المستوى ${levelVal}؟`)) {
        renderTable();
        return;
      }
      fetch('api_actions.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'set_student_level', target_id: targetId, target_level: Number(levelVal) })
      }).then(() => location.reload());
    }

    function toggleFreeze(targetId, freezeState) {
      fetch('api_actions.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'toggle_freeze_user', target_id: targetId, is_frozen: freezeState })
      }).then(() => location.reload());
    }

    function runGroupFreeze(university, level, freezeState) {
      fetch('api_actions.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'toggle_freeze_group', university: university, level: level, is_frozen: freezeState })
      }).then(() => location.reload());
    }

    function runAction(actionName, targetId) {
      if ((actionName === 'toggle_uni_admin' || actionName === 'toggle_super_admin') && !confirm('هل أنت متأكد من تغيير صلاحية هذا الحساب؟')) {
        return;
      }
      fetch('api_actions.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: actionName, target_id: targetId })
      }).then(() => location.reload());
    }

    renderAll();
  </script>
</body>
</html>