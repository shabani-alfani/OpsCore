<style>
    .sidebar { overflow-y: auto; }
    .opscore-sidebar-sections { padding-top: 16px; }
    .opscore-module-nav { display: grid; gap: 4px; }
    .opscore-module-nav a { align-items: center; border-left: 4px solid transparent; border-radius: 12px; color: #b6c2d7; display: flex; font-size: 14px; font-weight: 600; gap: 13px; min-height: 44px; padding: 8px 13px; text-decoration: none; }
    .opscore-module-nav a i { flex: 0 0 20px; font-size: 17px; text-align: center; width: 20px; }
    .opscore-module-nav a.active, .opscore-module-nav a:hover { background: #27334c; border-left-color: #8b5cf6; color: #fff; }
    .opscore-module-section { color: #8492ab; font-size: 10px; font-weight: 700; letter-spacing: .18em; margin: 20px 10px 8px; text-transform: uppercase; }
</style>
<aside class="sidebar">
    <a class="brand" href="{{ route('dashboard') }}">
        <span class="brand-icon"><i class="fas fa-cubes"></i></span>
        <span><span class="brand-title">OpsCore</span><span class="brand-subtitle">OPERATIONS WORKSPACE</span></span>
    </a>

    <div class="opscore-sidebar-sections">
        <nav class="opscore-module-nav" aria-label="Workspace">
            <a @class(['active' => request()->routeIs('dashboard')]) href="{{ route('dashboard') }}"><i class="fas fa-th-large"></i>Dashboard</a>
            <a @class(['active' => request()->routeIs('core-tasks')]) href="{{ route('core-tasks') }}"><i class="fas fa-check-square"></i>Task Core</a>
        </nav>

        <div class="opscore-module-section">Monitoring</div>
        <nav class="opscore-module-nav" aria-label="Monitoring">
            <a @class(['active' => request()->routeIs('server-monitor')]) href="{{ route('server-monitor') }}"><i class="fas fa-server"></i>Server Monitor</a>
            <a @class(['active' => request()->routeIs('database-monitor')]) href="{{ route('database-monitor') }}"><i class="fas fa-database"></i>Database Monitor</a>
            <a @class(['active' => request()->routeIs('ssl-monitor')]) href="{{ route('ssl-monitor') }}"><i class="fas fa-shield-alt"></i>SSL Monitor</a>
            <a @class(['active' => request()->routeIs('site-monitor')]) href="{{ route('site-monitor') }}"><i class="fas fa-globe"></i>Site Monitor</a>
        </nav>

        <div class="opscore-module-section">Operation</div>
        <nav class="opscore-module-nav" aria-label="Operation">
            <a @class(['active' => request()->routeIs('deployment-manager')]) href="{{ route('deployment-manager') }}"><i class="fas fa-rocket"></i>Deployment</a>
            <a @class(['active' => request()->routeIs('file-manager')]) href="{{ route('file-manager') }}"><i class="fas fa-folder-open"></i>File Manager</a>
        </nav>
    </div>

    <form class="logout" method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit"><i class="fas fa-sign-out-alt me-2"></i>Logout</button>
    </form>
</aside>
