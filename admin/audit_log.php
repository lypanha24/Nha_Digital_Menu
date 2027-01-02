<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/security.php';
requireAdminAuth();
header('Cache-Control: no-store');

$pdo = getDB();
ensureSecurityTables($pdo);

$eventLabels = [
    'LOGIN_OK'         => ['label' => staffT('ចូលប្រព័ន្ធជោគជ័យ'), 'badge' => 'bg-success', 'tone' => 'success', 'icon' => 'shield'],
    'LOGIN_FAILED'     => ['label' => staffT('វាយ Password ខុស'), 'badge' => 'bg-warning text-dark', 'tone' => 'warning', 'icon' => 'shield'],
    'LOGIN_LOCKOUT'    => ['label' => staffT('ចាក់សោ IP (Brute-Force)'), 'badge' => 'bg-danger', 'tone' => 'danger', 'icon' => 'shield'],
    'PASSWORD_CHANGED' => ['label' => staffT('ប្ដូរពាក្យសម្ងាត់'), 'badge' => 'bg-info text-dark', 'tone' => 'info', 'icon' => 'key-round'],
    'ORDER_CANCEL'     => ['label' => staffT('បោះបង់ Order'), 'badge' => 'bg-danger', 'tone' => 'danger', 'icon' => 'x'],
    'VOID_EDIT'        => ['label' => staffT('កែ/ដកមុខទំនិញ'), 'badge' => 'bg-warning text-dark', 'tone' => 'warning', 'icon' => 'pencil'],
    'DISCOUNT'         => ['label' => staffT('បញ្ចុះតម្លៃ Cashier'), 'badge' => 'bg-primary', 'tone' => 'info', 'icon' => 'wallet'],
    'MOVE_TABLE'       => ['label' => staffT('ប្ដូរតុ'), 'badge' => 'bg-secondary', 'tone' => 'neutral', 'icon' => 'layout-dashboard'],
    'SETTINGS'         => ['label' => staffT('កែការកំណត់ប្រព័ន្ធ'), 'badge' => 'bg-secondary', 'tone' => 'neutral', 'icon' => 'settings'],
];

$filterType = is_string($_GET['type'] ?? null) ? trim($_GET['type']) : '';
if ($filterType !== '' && !isset($eventLabels[$filterType])) $filterType = '';
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';

$where = [];
$params = [];
if ($filterType !== '') {
    $where[] = 'event_type = ?';
    $params[] = $filterType;
}
if ($q !== '') {
    $where[] = '(actor_name LIKE ? OR target_ref LIKE ? OR summary LIKE ? OR ip_address LIKE ?)';
    $like = '%' . $q . '%';
    $params = [...$params, $like, $like, $like, $like];
}
$sql = 'SELECT id, event_type, actor_name, actor_role, target_ref, summary, ip_address, created_at FROM audit_logs'
    . ($where ? (' WHERE ' . implode(' AND ', $where)) : '')
    . ' ORDER BY id DESC LIMIT 200';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

function buildAuditEntry(array $row, array $eventLabels): array
{
    $meta = $eventLabels[$row['event_type']] ?? [
        'label' => $row['event_type'],
        'badge' => 'bg-secondary',
        'tone'  => 'neutral',
        'icon'  => 'shield',
    ];
    $displayIp = formatDisplayIp((string)$row['ip_address']);
    $detail = [
        'heading'  => staffT('ព័ត៌មានលម្អិត'),
        'title'    => $meta['label'],
        'subtitle' => ($row['target_ref'] !== '' ? ($row['target_ref'] . ' · ') : '') . $row['created_at'],
        'icon'     => $meta['icon'],
        'badge'    => $row['event_type'],
        'tone'     => $meta['tone'],
        'fields'   => [
            ['Log ID', '#' . (int)$row['id']],
            [staffT('ពេលវេលា'), (string)$row['created_at']],
            [staffT('ប្រភេទ'), $meta['label'] . ' (' . $row['event_type'] . ')'],
            [staffT('អ្នកប្រើប្រាស់'), (string)$row['actor_name'] . ($row['actor_role'] !== '' ? (' (' . $row['actor_role'] . ')') : '')],
            [staffT('គោលដៅ'), (string)$row['target_ref'] ?: '—'],
            ['IP Address', $displayIp],
        ],
        'notes'    => [
            [staffT('ព័ត៌មានលម្អិត'), (string)$row['summary']],
        ],
    ];
    return [
        'id'         => (int)$row['id'],
        'event_type' => (string)$row['event_type'],
        'label'      => $meta['label'],
        'badge'      => $meta['badge'],
        'actor_name' => (string)$row['actor_name'],
        'actor_role' => (string)$row['actor_role'],
        'target_ref' => (string)$row['target_ref'],
        'summary'    => (string)$row['summary'],
        'ip_address' => $displayIp,
        'created_at' => (string)$row['created_at'],
        'detail'     => $detail,
    ];
}

$entries = array_map(static fn($r) => buildAuditEntry($r, $eventLabels), $logs);

if (($_GET['ajax'] ?? '') === '1') {
    jsonResponse([
        'success' => true,
        'count'   => count($entries),
        'rows'    => $entries,
    ]);
}

$fail24h = (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE event_type IN ('LOGIN_FAILED','LOGIN_LOCKOUT') AND created_at >= (NOW() - INTERVAL 24 HOUR)")->fetchColumn();
$void24h = (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE event_type IN ('ORDER_CANCEL','VOID_EDIT') AND created_at >= (NOW() - INTERVAL 24 HOUR)")->fetchColumn();
$disc24h = (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE event_type = 'DISCOUNT' AND created_at >= (NOW() - INTERVAL 24 HOUR)")->fetchColumn();
$activeLocks = (int)$pdo->query(
    'SELECT COUNT(*) FROM (
        SELECT ip_address FROM login_attempts
        WHERE attempted_at >= (NOW() - INTERVAL ' . LOGIN_WINDOW_MINUTES . ' MINUTE)
        GROUP BY ip_address HAVING COUNT(*) >= ' . LOGIN_MAX_ATTEMPTS . '
     ) t'
)->fetchColumn();
?>
<!doctype html>
<html lang="km">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e(staffL('កំណត់ត្រាសុវត្ថិភាព', 'Security Audit Log')) ?> — <?= e(shopName()) ?></title>
  <?php include __DIR__ . '/_styles.php'; ?>
  <style>
    #auditTableBody { transition: opacity .16s ease; }
    #auditTableBody.is-loading { opacity: .45; pointer-events: none; }
    .audit-table tbody tr.detail-row { cursor: pointer; }
  </style>
</head>
<body class="admin-app">
<?php include __DIR__ . '/_toolbar.php'; ?>
<div class="admin-layout">
<?php include __DIR__ . '/_sidebar.php'; ?>
<main class="admin-content">
  <header class="admin-page-head no-print">
    <div class="admin-page-head-left">
      <div class="admin-page-title-row">
        <h1><?= e(staffL('កំណត់ត្រាសុវត្ថិភាព (Audit Log)', 'Security Audit Log')) ?></h1>
        <span class="admin-count-pill"><?= count($entries) ?> <?= e(staffL('កំណត់ត្រា', 'events')) ?></span>
      </div>
      <p class="admin-page-sub"><?= e(staffL('តាមដានការចូលប្រព័ន្ធ ការប្ដូរតុ ការកែ/លុបទំនិញ Discount និងការកែ Settings', 'Monitor logins, table moves, voids, discounts, and system changes')) ?></p>
    </div>
    <div class="admin-page-actions">
      <a class="btn btn-outline-primary" href="report-export?type=security_audit&from=<?= rawurlencode(date('Y-m-01')) ?>&to=<?= rawurlencode(date('Y-m-d')) ?>" data-ui-icon="download"><?= e(staffL('Export ខែនេះ (.CSV)', 'Export Month (.CSV)')) ?></a>
      <a class="btn btn-outline-secondary" target="_blank" rel="noopener" href="report-export?type=security_audit&format=print&from=<?= rawurlencode(date('Y-m-01')) ?>&to=<?= rawurlencode(date('Y-m-d')) ?>" data-ui-icon="printer"><?= e(staffL('Print PDF', 'Print PDF')) ?></a>
    </div>
  </header>

  <div class="stat-grid" style="margin-bottom:18px">
    <div class="stat-card">
      <div class="stat-label"><?= e(staffT('វាយ Password ខុស (24h)')) ?></div>
      <div class="stat-value" style="color:<?= $fail24h > 0 ? '#dc2626' : 'inherit' ?>"><?= $fail24h ?></div>
    </div>
    <div class="stat-card">
      <div class="stat-label"><?= e(staffT('IP កំពុងជាប់សោ')) ?></div>
      <div class="stat-value" style="color:<?= $activeLocks > 0 ? '#dc2626' : 'inherit' ?>"><?= $activeLocks ?></div>
    </div>
    <div class="stat-card">
      <div class="stat-label"><?= e(staffT('លុប / កែ Order (24h)')) ?></div>
      <div class="stat-value"><?= $void24h ?></div>
    </div>
    <div class="stat-card">
      <div class="stat-label"><?= e(staffT('បញ្ចុះតម្លៃ Cashier (24h)')) ?></div>
      <div class="stat-value"><?= $disc24h ?></div>
    </div>
  </div>

  <div class="panel-card detail-list-panel">
    <form method="get" id="auditFilterForm" style="display:flex;flex-wrap:wrap;gap:10px;align-items:end;margin-bottom:16px">
      <label style="display:grid;gap:4px;font-size:13px;font-weight:700">
        <?= e(staffT('ប្រភេទសកម្មភាព')) ?>
        <select name="type" id="auditTypeSelect" class="form-select" style="min-width:210px">
          <option value=""><?= e(staffT('ទាំងអស់')) ?></option>
          <?php foreach ($eventLabels as $k => $meta): ?>
            <option value="<?= e($k) ?>" <?= $filterType === $k ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label style="display:grid;gap:4px;font-size:13px;font-weight:700;flex:1;min-width:180px">
        <?= e(staffT('ស្វែងរក (ឈ្មោះ / IP / Order)')) ?>
        <input type="search" name="q" id="auditSearchInput" class="form-control" value="<?= e($q) ?>" placeholder="admin, 127.0.0.1, SB-..." autocomplete="off">
      </label>
      <button type="submit" class="btn btn-primary" style="width:auto" data-ui-icon="search"><?= e(staffT('ស្វែងរក')) ?></button>
      <button type="button" id="auditClearBtn" class="btn btn-outline-secondary" style="width:auto" <?= ($filterType === '' && $q === '') ? 'hidden' : '' ?>><?= e(staffT('លុបការច្រោះ')) ?></button>
      <span id="auditCountPill" class="badge bg-secondary" style="margin-left:auto;align-self:center;font-size:12px"><?= count($entries) ?></span>
    </form>

    <div style="overflow-x:auto">
      <table class="table align-middle data-table detail-table audit-table" data-detail-table="1">
        <thead>
          <tr>
            <th><?= e(staffT('ពេលវេលា')) ?></th>
            <th><?= e(staffT('ប្រភេទ')) ?></th>
            <th><?= e(staffT('អ្នកប្រើប្រាស់')) ?></th>
            <th><?= e(staffT('គោលដៅ')) ?></th>
            <th><?= e(staffT('ព័ត៌មានលម្អិត')) ?></th>
            <th>IP</th>
            <th class="row-chevron" aria-label="<?= e(staffT('ព័ត៌មានលម្អិត')) ?>"></th>
          </tr>
        </thead>
        <tbody id="auditTableBody">
          <?php foreach ($entries as $item): ?>
            <tr class="detail-row" data-row-detail="<?= e(json_encode($item['detail'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) ?>">
              <td style="white-space:nowrap;font-size:12.5px"><?= e($item['created_at']) ?></td>
              <td><span class="badge <?= e($item['badge']) ?>"><?= e($item['label']) ?></span></td>
              <td><strong><?= e($item['actor_name']) ?></strong><?php if ($item['actor_role'] !== ''): ?> <small style="color:var(--admin-muted,#64748b)">(<?= e($item['actor_role']) ?>)</small><?php endif; ?></td>
              <td><code><?= e($item['target_ref']) ?></code></td>
              <td style="font-size:13px"><?= e($item['summary']) ?></td>
              <td style="white-space:nowrap"><code><?= e($item['ip_address']) ?></code></td>
              <td class="row-chevron"><button type="button" class="detail-trigger" data-row-open aria-label="<?= e(staffT('មើលព័ត៌មានលម្អិត')) ?>" data-ui-icon="chevron-right"></button></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$entries): ?>
            <tr><td colspan="7" style="text-align:center;padding:24px"><?= e(staffT('មិនទាន់មានកំណត់ត្រាសកម្មភាពទេ។')) ?></td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>
</div>
<script>
(() => {
  const form = document.getElementById('auditFilterForm');
  const typeSel = document.getElementById('auditTypeSelect');
  const searchInput = document.getElementById('auditSearchInput');
  const clearBtn = document.getElementById('auditClearBtn');
  const tbody = document.getElementById('auditTableBody');
  const countPill = document.getElementById('auditCountPill');
  if (!form || !typeSel || !searchInput || !tbody) return;

  const emptyText = <?= json_encode(staffT('មិនទាន់មានកំណត់ត្រាសកម្មភាពទេ។'), JSON_UNESCAPED_UNICODE) ?>;
  const viewDetailLabel = <?= json_encode(staffT('មើលព័ត៌មានលម្អិត'), JSON_UNESCAPED_UNICODE) ?>;
  let controller = null;
  let debounceTimer = null;

  function cell(tag, text, cls, style) {
    const n = document.createElement(tag);
    if (cls) n.className = cls;
    if (style) n.style.cssText = style;
    if (text != null) n.textContent = String(text);
    return n;
  }

  function renderRows(rows) {
    tbody.replaceChildren();
    if (countPill) countPill.textContent = String(rows.length);
    if (!rows.length) {
      const tr = document.createElement('tr');
      const td = cell('td', emptyText, '', 'text-align:center;padding:24px');
      td.colSpan = 7;
      tr.append(td);
      tbody.append(tr);
      return;
    }
    rows.forEach(item => {
      const tr = document.createElement('tr');
      tr.className = 'detail-row';
      tr.dataset.rowDetail = JSON.stringify(item.detail);

      const tdTime = cell('td', item.created_at, '', 'white-space:nowrap;font-size:12.5px');
      const tdType = document.createElement('td');
      tdType.append(cell('span', item.label, 'badge ' + item.badge));

      const tdActor = document.createElement('td');
      tdActor.append(cell('strong', item.actor_name));
      if (item.actor_role) {
        tdActor.append(document.createTextNode(' '), cell('small', '(' + item.actor_role + ')', '', 'color:var(--admin-muted,#64748b)'));
      }

      const tdTarget = document.createElement('td');
      tdTarget.append(cell('code', item.target_ref));

      const tdSummary = cell('td', item.summary, '', 'font-size:13px');

      const tdIp = cell('td', '', '', 'white-space:nowrap');
      tdIp.append(cell('code', item.ip_address));

      const tdChev = cell('td', '', 'row-chevron');
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'detail-trigger';
      btn.dataset.rowOpen = '';
      btn.dataset.uiIcon = 'chevron-right';
      btn.setAttribute('aria-label', viewDetailLabel);
      tdChev.append(btn);

      tr.append(tdTime, tdType, tdActor, tdTarget, tdSummary, tdIp, tdChev);
      tbody.append(tr);
    });
  }

  async function loadAudit() {
    const type = typeSel.value.trim();
    const q = searchInput.value.trim();
    if (clearBtn) clearBtn.hidden = (type === '' && q === '');

    const qs = new URLSearchParams();
    if (type) qs.set('type', type);
    if (q) qs.set('q', q);
    const cleanUrl = qs.toString() ? ('audit-log?' + qs.toString()) : 'audit-log';
    try { history.replaceState(null, '', cleanUrl); } catch {}

    qs.set('ajax', '1');
    if (controller) controller.abort();
    controller = new AbortController();
    tbody.classList.add('is-loading');
    try {
      const res = await fetch('audit-log?' + qs.toString(), {
        cache: 'no-store',
        headers: { 'Accept': 'application/json' },
        signal: controller.signal
      });
      if (!res.ok) throw new Error('HTTP ' + res.status);
      const data = await res.json();
      if (data.success && Array.isArray(data.rows)) {
        renderRows(data.rows);
      }
    } catch (err) {
      if (err.name !== 'AbortError') console.error(err);
    } finally {
      tbody.classList.remove('is-loading');
    }
  }

  typeSel.addEventListener('change', loadAudit);
  searchInput.addEventListener('input', () => {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(loadAudit, 220);
  });
  form.addEventListener('submit', e => {
    e.preventDefault();
    clearTimeout(debounceTimer);
    loadAudit();
  });
  clearBtn?.addEventListener('click', () => {
    typeSel.value = '';
    searchInput.value = '';
    loadAudit();
  });
})();
</script>
</body>
</html>
