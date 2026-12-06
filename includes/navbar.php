<?php
/**
 * EduSync Top Navigation Bar (with Breadcrumb & Desktop/Mobile Sidebar Toggle)
 */
$currentUser = getCurrentUser();
$role = $currentUser['role_name'] ?? 'User';
?>
<header class="app-header">
    <div class="header-left">
        <button type="button" class="sidebar-toggle-btn d-lg-none" aria-label="Open Navigation Menu">
            <i class="bi bi-list"></i>
        </button>
        <button type="button" class="btn btn-sm btn-light border d-none d-lg-inline-flex align-items-center justify-content-center sidebar-desktop-toggle" aria-label="Collapse Sidebar" style="width:36px;height:36px;">
            <i class="bi bi-layout-sidebar-inset"></i>
        </button>
        <div class="header-title">
            <h4><?= htmlspecialchars($pageTitle ?? 'Dashboard') ?></h4>
            <div class="header-breadcrumb small text-muted" style="font-size:0.74rem;">
                <span>EduSync</span> &rsaquo; <span><?= htmlspecialchars($role) ?></span> &rsaquo; <span class="text-primary fw-semibold"><?= htmlspecialchars($pageTitle ?? 'Dashboard') ?></span>
            </div>
        </div>
    </div>

    <div class="header-right">
        <?php if ($role === 'Faculty'): ?>
            <a href="/edu/faculty/start-attendance.php" class="btn btn-sm btn-primary d-none d-md-inline-flex align-items-center gap-1">
                <i class="bi bi-qr-code"></i><span>Start QR</span>
            </a>
            <a href="/edu/faculty/start-classroom.php" class="btn btn-sm btn-outline-primary d-none d-lg-inline-flex align-items-center gap-1">
                <i class="bi bi-broadcast"></i><span>Start Classroom</span>
            </a>
        <?php elseif ($role === 'Student'): ?>
            <a href="/edu/student/scan-attendance.php" class="btn btn-sm btn-primary d-none d-md-inline-flex align-items-center gap-1">
                <i class="bi bi-qr-code-scan"></i><span>Scan QR</span>
            </a>
            <a href="/edu/student/join-classroom.php" class="btn btn-sm btn-outline-primary d-none d-lg-inline-flex align-items-center gap-1">
                <i class="bi bi-box-arrow-in-right"></i><span>Join Class</span>
            </a>
        <?php endif; ?>

        <!-- User Profile Dropdown -->
        <div class="dropdown">
            <button class="btn btn-light d-flex align-items-center gap-2 p-1 pe-2 rounded-pill border" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <div class="avatar-circle" style="width:32px; height:32px; font-size:0.85rem;">
                    <?= strtoupper(substr($currentUser['username'] ?? 'U', 0, 1)) ?>
                </div>
                <span class="small fw-semibold text-dark d-none d-sm-inline"><?= htmlspecialchars($currentUser['username'] ?? 'Account') ?></span>
                <i class="bi bi-chevron-down text-muted small"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow border-0 p-2 mt-2">
                <li class="px-3 py-2 border-bottom mb-2">
                    <div class="fw-bold text-dark"><?= htmlspecialchars($currentUser['profile']['name'] ?? $currentUser['username'] ?? 'User') ?></div>
                    <div class="text-muted small"><?= htmlspecialchars($currentUser['email'] ?? '') ?></div>
                    <span class="badge badge-custom badge-primary mt-1"><?= htmlspecialchars($role) ?></span>
                </li>
                <?php if ($role === 'Student'): ?>
                    <li><a class="dropdown-item rounded small" href="/edu/student/profile.php"><i class="bi bi-person me-2"></i>My Profile</a></li>
                    <li><a class="dropdown-item rounded small" href="/edu/student/performance.php"><i class="bi bi-speedometer2 me-2"></i>My Performance</a></li>
                <?php elseif ($role === 'Faculty'): ?>
                    <li><a class="dropdown-item rounded small" href="/edu/faculty/dashboard.php"><i class="bi bi-person-workspace me-2"></i>Faculty Desk</a></li>
                <?php elseif ($role === 'Admin'): ?>
                    <li><a class="dropdown-item rounded small" href="/edu/admin/settings.php"><i class="bi bi-gear me-2"></i>System Settings</a></li>
                <?php endif; ?>
                <li><hr class="dropdown-divider my-1"></li>
                <li><a class="dropdown-item rounded small text-danger" href="/edu/logout.php"><i class="bi bi-box-arrow-right me-2"></i>Sign Out</a></li>
            </ul>
        </div>
    </div>
</header>
