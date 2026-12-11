<?php
require_once 'includes/auth_admin.php';
require_once 'db.php';

$page_title = 'Visitor Logs';
$menu = 'visitor_logs';

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS login_history (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT DEFAULT NULL,
        username VARCHAR(100) NOT NULL,
        role VARCHAR(20) DEFAULT 'user',
        login_time DATETIME DEFAULT CURRENT_TIMESTAMP,
        ip_address VARCHAR(50) DEFAULT NULL,
        user_agent TEXT DEFAULT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("ALTER TABLE login_history ADD COLUMN IF NOT EXISTS user_agent TEXT DEFAULT NULL");
} catch (Exception $e) {
}

$filter_role = $_GET['role'] ?? '';
$filter_user = trim($_GET['username'] ?? '');
$where = [];
$params = [];

if ($filter_role !== '') {
    $where[] = "role = ?";
    $params[] = $filter_role;
}
if ($filter_user !== '') {
    $where[] = "username LIKE ?";
    $params[] = "%$filter_user%";
}

$whereSQL = $where ? "WHERE " . implode(" AND ", $where) : "";

$totalStmt = $pdo->prepare("SELECT COUNT(*) FROM login_history $whereSQL");
$totalStmt->execute($params);
$total = (int)$totalStmt->fetchColumn();

$logsStmt = $pdo->prepare("
    SELECT id, username, role, login_time, ip_address, user_agent
    FROM login_history
    $whereSQL
    ORDER BY login_time DESC
    LIMIT 200
");
$logsStmt->execute($params);
$visitor_logs = $logsStmt->fetchAll();

require_once 'includes/header_admin.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h5 class="mb-0">Visitor Logs</h5>
        <small class="text-muted">Admin &amp; member login history — automatically recorded on every login</small>
    </div>
    <span class="badge bg-dark">Total: <?= $total ?> records</span>
</div>

<div class="card mb-3 shadow-sm">
  <div class="card-body py-2">
    <form method="GET" class="d-flex gap-2 align-items-end flex-wrap">
      <div>
        <label class="form-label mb-0 small fw-bold">Role</label>
        <select name="role" class="form-select form-select-sm" onchange="this.form.submit()">
          <option value="">All</option>
          <option value="admin" <?= $filter_role === 'admin' ? 'selected' : '' ?>>Admin</option>
          <option value="user" <?= $filter_role === 'user' ? 'selected' : '' ?>>User</option>
        </select>
      </div>
      <div>
        <label class="form-label mb-0 small fw-bold">Username</label>
        <input type="text" name="username" class="form-control form-control-sm" value="<?= htmlspecialchars($filter_user, ENT_QUOTES, 'UTF-8') ?>" placeholder="Search username...">
      </div>
      <button type="submit" class="btn btn-sm btn-primary">Filter</button>
      <a href="visitor_logs.php" class="btn btn-sm btn-outline-secondary">Reset</a>
    </form>
  </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-striped table-hover mb-0 align-middle">
                <thead class="table-dark">
                    <tr>
                        <th>#</th>
                        <th>Username</th>
                        <th>Role</th>
                        <th>Login Time</th>
                        <th>IP Address</th>
                        <th>Device / Browser</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($visitor_logs)): ?>
                        <?php foreach ($visitor_logs as $i => $log): ?>
                            <?php
                            $ua = $log['user_agent'] ?? '';
                            $device = '—';
                            if ($ua !== '') {
                                if (preg_match('/(iPhone|iPad|Android|Mobile)/i', $ua, $m)) {
                                    $device = $m[1];
                                } elseif (stripos($ua, 'Windows') !== false) {
                                    $device = 'Windows';
                                } elseif (stripos($ua, 'Mac') !== false) {
                                    $device = 'Mac';
                                } elseif (stripos($ua, 'Linux') !== false) {
                                    $device = 'Linux';
                                } else {
                                    $device = 'Desktop';
                                }

                                if (preg_match('/(Chrome|Firefox|Safari|Edge|Opera)\/[\d.]+/i', $ua, $mb)) {
                                    $device .= ' · ' . $mb[1];
                                }
                            }
                            $roleColor = $log['role'] === 'admin' ? 'bg-primary' : 'bg-success';
                            ?>
                            <tr>
                                <td class="text-muted small"><?= $i + 1 ?></td>
                                <td><strong><?= htmlspecialchars((string)$log['username'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                <td><span class="badge <?= $roleColor ?>"><?= htmlspecialchars((string)$log['role'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td><?= date('d/m/Y H:i:s', strtotime((string)$log['login_time'])) ?></td>
                                <td class="text-muted small"><?= htmlspecialchars((string)($log['ip_address'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="small text-muted" title="<?= htmlspecialchars((string)$ua, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($device, ENT_QUOTES, 'UTF-8') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">
                                No login history yet.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>