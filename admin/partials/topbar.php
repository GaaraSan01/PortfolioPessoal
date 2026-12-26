<header class="admin-topbar">
    <div class="topbar-left">
        <button type="button" class="admin-menu-toggle" aria-controls="admin-sidebar" aria-expanded="false">Menu</button>
        <h1 class="page-title"><?= htmlspecialchars($pageTitle ?? 'Admin') ?></h1>
    </div>
    <div class="topbar-right">
        <span class="topbar-user"><?= htmlspecialchars($_SESSION['admin_user'] ?? 'Admin') ?></span>
        <form action="<?= admin_url('logout.php') ?>" method="POST" style="display:inline;">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <button type="submit" class="btn-logout" style="background:transparent; cursor:pointer;">Sair</button>
        </form>
    </div>
</header>
