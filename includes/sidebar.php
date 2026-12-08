<?php declare(strict_types=1); ?>
<aside class="main-sidebar sidebar-dark-primary elevation-4">
    <a href="<?= e(BASE_URL . $homePath) ?>" class="brand-link">
        <img src="<?= e(BASE_URL) ?>/assets/img/kenram-logo.jpg" alt="Kenram Palm Oil" class="brand-logo">
        <span class="brand-text font-weight-light">ePalmHaul</span>
    </a>
    <div class="sidebar">
        <nav class="mt-2">
            <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" role="menu">
                <?php
                $items = menu_for((string) ($currentUser['role'] ?? ''));
                foreach ($items as $key => [$label, $icon, $href]) :
                    $active = $activeMenu === $key ? ' active' : '';
                ?>
                <li class="nav-item">
                    <a href="<?= e(BASE_URL . $href) ?>" class="nav-link<?= $active ?>">
                        <i class="nav-icon <?= e($icon) ?>"></i>
                        <p>
                            <?= e($label) ?>
                            <?php if ($key === 'notifications' && $unreadNotifications > 0) : ?>
                                <span class="badge badge-danger right" id="side-unread"><?= (int) $unreadNotifications ?></span>
                            <?php endif; ?>
                        </p>
                    </a>
                </li>
                <?php endforeach; ?>
            </ul>
        </nav>
    </div>
</aside>
