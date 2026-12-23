<?php
// [key, label, icon, link, permission]
$menu = [
  ['dashboard', 'Dashboard',   'bi-speedometer2',  'modules/dashboard/index.php', 'dashboard.view'],
  ['medicines', 'Medicines',   'bi-capsule',       'modules/medicines/index.php', 'medicines.view'],
  ['sales',     'Sales / POS', 'bi-cart-check',    'modules/sales/index.php',     'sales.pos|sales.view'],
  ['purchases', 'Purchases',   'bi-truck',         'modules/purchases/index.php', 'purchases.manage'],
  ['customers', 'Customers',   'bi-people',        'modules/customers/index.php', 'customers.manage'],
  ['suppliers', 'Suppliers',   'bi-building',      'modules/suppliers/index.php', 'suppliers.manage'],
  ['inventory', 'Inventory',   'bi-boxes',         'modules/inventory/index.php', 'inventory.view'],
  ['reports',   'Reports',     'bi-graph-up-arrow','modules/reports/index.php',   'reports.view'],
  ['users',     'Users & permissions', 'bi-shield-lock', 'modules/users/index.php', 'users.manage'],
  ['settings',  'Settings',    'bi-gear',          'modules/settings/index.php',  'settings.manage'],
];
$logo = setting('logo');
?>
<aside class="sidebar" id="sidebar">
  <a class="brand" href="<?= e(url('modules/dashboard/index.php')) ?>">
    <?php if ($logo): ?><img src="<?= e(url('assets/uploads/logo/' . $logo)) ?>" alt=""><?php else: ?><i class="bi bi-plus-square-fill"></i><?php endif; ?>
    <span><?= e(setting('pharmacy_name', 'Pharmacy')) ?></span>
  </a>
  <nav>
    <?php foreach ($menu as [$key, $label, $icon, $link, $perm]):
      $ok = false; foreach (explode('|', $perm) as $pp) if (can($pp)) $ok = true;
      if (!$ok) continue;
      if ($key === 'sales' && !can('sales.pos')) $link = 'modules/sales/list.php'; ?>
      <a class="nav-item-link <?= $navKey === $key ? 'active' : '' ?>" href="<?= e(url($link)) ?>">
        <i class="bi <?= e($icon) ?>"></i><span><?= e($label) ?></span>
      </a>
    <?php endforeach; ?>
  </nav>
</aside>
<div class="sidebar-backdrop" id="backdrop"></div>
