<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>KÖKSAN DMS</title>
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
    
    <script>
        if (localStorage.getItem('sidebarCollapsed') === 'true') {
            document.documentElement.classList.add('sidebar-collapsed');
        }
        if (localStorage.getItem('iso10013TipsEnabled') === 'false') {
            document.documentElement.classList.add('iso10013-tips-hidden');
        }
        if (localStorage.getItem('dmsTheme') === 'dark') {
            document.documentElement.classList.add('dark-mode');
        }
    </script>

    <script src="https://unpkg.com/lucide@latest"></script>

    @stack('styles')
    <link rel="stylesheet" href="{{ asset('css/dms-ui-enhancements.css') }}?v={{ file_exists(public_path('css/dms-ui-enhancements.css')) ? filemtime(public_path('css/dms-ui-enhancements.css')) : '1' }}">

    <style>
        /* Tom Select'in senin modern temana uyması için ufak dokunuşlar */
        .ts-control {
            border-radius: 6px;
            padding: 10px 12px;
            border-color: var(--border-color);
            font-size: 0.95rem;
        }

        .ts-control.focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.25rem rgba(59, 130, 246, 0.25);
        }

        /* BİLDİRİM VE ÇAN ANİMASYON STİLLERİ */
        .notification-badge {
            position: absolute;
            top: -2px;
            right: -2px;
            background: var(--danger-color);
            color: white;
            font-size: 0.65rem;
            font-weight: bold;
            width: 18px;
            height: 18px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid var(--surface-color);
        }

        /* YENİ: Çan Yanıp Sönme ve Sallanma Animasyonu */
        @keyframes bell-glow-shake {
            0% { filter: drop-shadow(0 0 0 rgba(239, 68, 68, 0)); color: var(--text-color); transform: rotate(0deg); }
            10% { transform: rotate(15deg); }
            20% { transform: rotate(-10deg); }
            30% { transform: rotate(5deg); }
            40% { transform: rotate(-5deg); }
            50% { 
                filter: drop-shadow(0 0 8px rgba(239, 68, 68, 0.8)); 
                color: var(--danger-color); 
                transform: rotate(0deg) scale(1.1); 
            }
            100% { filter: drop-shadow(0 0 0 rgba(239, 68, 68, 0)); color: var(--text-color); transform: rotate(0deg); }
        }

        .notification-btn.has-unread svg {
            animation: bell-glow-shake 2s infinite ease-in-out;
            fill: rgba(239, 68, 68, 0.1); /* Hafif kırmızı iç dolgu */
        }

        .pulse-badge-animation {
            animation: super-pulse 1s ease-in-out infinite;
        }

        @keyframes super-pulse {
            0% { transform: scale(1); box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.7); }
            50% { transform: scale(1.3); box-shadow: 0 0 0 6px rgba(239, 68, 68, 0); }
            100% { transform: scale(1); box-shadow: 0 0 0 0 rgba(239, 68, 68, 0); }
        }

        .notification-dropdown {
            position: absolute;
            top: 45px;
            right: 0;
            width: 320px;
            background: var(--surface-color);
            border-radius: var(--border-radius);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            border: 1px solid var(--border-color);
            display: none;
            z-index: 1000;
            overflow: hidden;
        }

        .notification-dropdown.show {
            display: block;
            animation: slideDown 0.2s ease;
        }

        .dropdown-header {
            padding: 15px;
            border-bottom: 1px solid var(--border-color);
            background: var(--bg-color);
        }

        .notification-item {
            display: flex;
            padding: 12px 15px;
            border-bottom: 1px solid var(--border-color);
            text-decoration: none;
            color: inherit;
            transition: background 0.2s;
        }

        .notification-item:hover { background: var(--bg-color); }
        .notification-item.unread { background: #f0fdf4; }
        .notif-icon { margin-right: 12px; color: var(--accent-color); }
        .notif-title { font-weight: 600; font-size: 0.9rem; margin-bottom: 3px; }
        .notif-desc { font-size: 0.8rem; color: var(--text-muted); line-height: 1.3; margin-bottom: 5px; }
        .notif-time { font-size: 0.75rem; color: #94a3b8; }

        body.guest-mode .app-container {
            display: flex; justify-content: center; align-items: center; min-height: 100vh; background: var(--bg-color);
        }
        body.guest-mode .sidebar, body.guest-mode .modern-sidebar, body.guest-mode .topbar { display: none !important; }
        body.guest-mode .main-content { margin-left: 0 !important; width: 100%; display: flex; justify-content: center; align-items: center; padding: 0; }
        body.guest-mode .content-area { width: 100%; max-width: 1200px; }

        /* --- FAVORİLER SAĞ PANEL --- */
        .favorites-overlay {
            position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background: rgba(15, 23, 42, 0.4); backdrop-filter: blur(4px);
            z-index: 1040; opacity: 0; visibility: hidden; transition: all 0.3s ease;
        }
        .favorites-overlay.show { opacity: 1; visibility: visible; }
        .favorites-drawer {
            position: fixed; top: 0; right: -400px; width: 400px; max-width: 100%;
            height: 100vh; background: rgba(255, 255, 255, 0.98); backdrop-filter: blur(20px);
            box-shadow: -5px 0 25px rgba(0, 0, 0, 0.1); z-index: 1050; display: flex;
            flex-direction: column; transition: right 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border-left: 1px solid var(--border-color);
        }
        .favorites-drawer.open { right: 0; }
        .drawer-header { padding: 20px; border-bottom: 1px solid var(--border-color); background: #f8fafc; display: flex; flex-direction: column; gap: 15px; }
        .drawer-body { padding: 0; overflow-y: auto; flex-grow: 1; position: relative; }

        @keyframes spin { from { transform: translateY(-50%) rotate(0deg); } to { transform: translateY(-50%) rotate(360deg); } }
        .spin { animation: spin 1s linear infinite; }

        /* FAVORİLER DÜZENLE MODU */
        #favDrawerBody.edit-mode-active a[href*="/documents/"] { pointer-events: none; opacity: 0.4; }
        #favDrawerBody.edit-mode-active a.btn-outline-primary { display: none !important; }
        #favDrawerBody.edit-mode-active .toggle-fav-btn { border-color: var(--danger-color) !important; background: #fef2f2 !important; animation: pulse-red 1.5s infinite; }
        #favDrawerBody.edit-mode-active .toggle-fav-btn svg { color: var(--danger-color) !important; fill: rgba(239, 68, 68, 0.2) !important; }

        @keyframes pulse-red { 0% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.4); } 70% { box-shadow: 0 0 0 6px rgba(239, 68, 68, 0); } 100% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0); } }

        /* --- ISO 10013:2021 BAĞLAMSAL İPUCU ROZETLERİ & POPOVER --- */
        html.iso10013-tips-hidden .iso10013-tip-trigger,
        html.iso10013-tips-hidden .iso10013-tab-clause {
            display: none !important;
        }
        .iso10013-tab-clause {
            font-size: 0.64rem;
            font-weight: 700;
            color: #1d4ed8;
            background: #eff6ff;
            border: 1px solid #dbeafe;
            padding: 1px 6px;
            border-radius: 999px;
            white-space: nowrap;
            margin-left: auto;
        }
        .iso10013-tip-trigger {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 2px 8px 2px 5px;
            margin-left: 6px;
            font-size: 0.7rem;
            font-weight: 700;
            letter-spacing: 0.2px;
            color: #1d4ed8;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            border-radius: 999px;
            cursor: pointer;
            vertical-align: middle;
            line-height: 1.3;
            transition: all 0.15s ease;
        }
        .iso10013-tip-trigger:hover,
        .iso10013-tip-trigger:focus {
            background: #dbeafe;
            border-color: #3b82f6;
            color: #1e3a8a;
            outline: none;
        }
        .iso10013-tip-dot {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 14px;
            height: 14px;
            border-radius: 50%;
            background: #2563eb;
            color: #fff;
            font-size: 0.65rem;
            font-weight: 800;
            font-style: italic;
            font-family: Georgia, serif;
        }
        #iso10013Popover {
            position: fixed;
            z-index: 10050;
            width: 340px;
            max-width: calc(100vw - 24px);
            background: #ffffff;
            border: 1px solid #bfdbfe;
            border-top: 3px solid #1d4ed8;
            border-radius: 10px;
            box-shadow: 0 18px 36px -10px rgba(15, 23, 42, 0.25);
            padding: 14px 16px;
            display: none;
        }
        .iso10013-topbar-menu {
            position: absolute;
            top: 44px;
            right: 0;
            width: 270px;
            background: #fff;
            border: 1px solid var(--border-color);
            border-radius: 10px;
            box-shadow: 0 14px 30px rgba(15, 23, 42, 0.15);
            padding: 12px;
            display: none;
            z-index: 1020;
        }
        .iso10013-topbar-menu.show {
            display: block;
        }

        @media (max-width: 768px) { .brand-text { display: none; } }

        .app-container { display: flex; min-height: 100vh; width: 100%; margin: 0; padding: 0; gap: 0 !important; }
        .modern-sidebar {
            width: 260px; background-color: #111827; border-right: 1px solid #374151;
            padding: 1.5rem 1rem; height: 100vh; overflow-y: auto; font-family: 'Inter', system-ui, sans-serif;
            position: sticky; top: 0; flex-shrink: 0; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .main-content {
            flex: 1; min-width: 0; margin-left: 0 !important; padding: 0;
            display: flex; flex-direction: column; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        html.sidebar-collapsed .modern-sidebar { width: 0 !important; padding-left: 0 !important; padding-right: 0 !important; border-right: none; overflow: hidden; }

        .sidebar-nav { list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 0.25rem; }
        .nav-section { font-size: 0.75rem; font-weight: 700; color: #9ca3af; letter-spacing: 0.05em; margin-top: 1.5rem; margin-bottom: 0.5rem; padding-left: 0.75rem; }
        .nav-link { display: flex; align-items: center; gap: 0.75rem; padding: 0.65rem 0.75rem; color: #e5e7eb; text-decoration: none; border-radius: 0.5rem; font-size: 0.875rem; font-weight: 500; transition: all 0.2s ease-in-out; }
        .nav-icon { width: 1.25rem; height: 1.25rem; color: #9ca3af; transition: color 0.2s; }
        .nav-link:hover { background-color: #1f2937; color: #ffffff; transform: translateX(3px); }
        .nav-link:hover .nav-icon { color: #ffffff; }
        .nav-link.active { background-color: #374151; color: #60a5fa; font-weight: 600; }
        .nav-link.active .nav-icon { color: #60a5fa; }
        .nav-item.has-submenu { flex-direction: column; align-items: stretch; }
        .nav-submenu { list-style: none; padding: 0; margin: 0; display: none; padding-left: 2rem; margin-top: 0.25rem; }
        .nav-submenu.open { display: flex; flex-direction: column; gap: 0.25rem; animation: slideDown 0.2s ease-out forwards; }
        .submenu-icon { width: 1rem; height: 1rem; margin-left: auto; transition: transform 0.2s ease; }
        .nav-group-toggle.open .submenu-icon { transform: rotate(180deg); }

        .nav-link-special { border: 1px dashed rgba(139, 92, 246, 0.4); background: transparent !important; transition: all 0.3s ease; }
        .nav-link-special .nav-icon { color: #8b5cf6; }
        .nav-link-special:hover { background: rgba(139, 92, 246, 0.1) !important; border-color: rgba(139, 92, 246, 0.6); color: #ffffff; }
        .nav-link-special:hover .nav-icon { color: #a78bfa; }
        .nav-link-special.active { background: linear-gradient(90deg, #6366f1 0%, #8b5cf6 100%) !important; color: #ffffff; border: 1px solid transparent; box-shadow: 0 4px 6px -1px rgba(99, 102, 241, 0.4); }
        .nav-link-special.active .nav-icon { color: #ffffff; }
    </style>
</head>

<body class="{{ auth()->guest() ? 'guest-mode' : '' }}">

    <div class="app-container">
        @auth
            <aside class="modern-sidebar" id="dmsModernSidebar">
                <div class="dms-mobile-sidebar-header">
                    <span class="dms-mobile-sidebar-brand">
                        <i data-lucide="layers" style="width: 18px; height: 18px; color: #60a5fa;"></i>
                        <span>KÖKSAN DMS</span>
                    </span>
                    <button type="button" id="dmsMobileSidebarCloseBtn" class="dms-mobile-sidebar-close"
                        aria-label="{{ __('Menüyü Kapat') }}" title="{{ __('Menüyü Kapat') }}">
                        <i data-lucide="x" style="width: 20px; height: 20px;"></i>
                    </button>
                </div>
                <div class="dms-mobile-tools-strip" aria-label="{{ __('Hızlı Araçlar') }}">
                    <button type="button" id="dmsMobileThemeBtn" class="dms-mobile-tool-btn">
                        <i data-lucide="moon" style="width: 15px; height: 15px;"></i>
                        <span id="dmsMobileThemeLabel">{{ __('Tema') }}</span>
                    </button>
                    <button type="button" id="dmsMobileFavBtn" class="dms-mobile-tool-btn">
                        <i data-lucide="star" style="width: 15px; height: 15px; color: #f59e0b;"></i>
                        <span>{{ __('Favoriler') }}</span>
                    </button>
                    <button type="button" id="dmsMobileIsoBtn" class="dms-mobile-tool-btn">
                        <i data-lucide="award" style="width: 15px; height: 15px; color: #60a5fa;"></i>
                        <span>ISO 10013</span>
                    </button>
                    <button type="button" id="dmsMobileWhatsNewBtn" class="dms-mobile-tool-btn">
                        <i data-lucide="sparkles" style="width: 15px; height: 15px; color: #a78bfa;"></i>
                        <span>{{ __('Yenilikler') }}</span>
                    </button>
                    <a href="{{ route('language.switch', app()->getLocale() === 'tr' ? 'en' : 'tr') }}" class="dms-mobile-tool-btn" style="grid-column: span 2;">
                        <i data-lucide="globe" style="width: 15px; height: 15px; color: #38bdf8;"></i>
                        <span>{{ app()->getLocale() === 'tr' ? 'Dil: Türkçe → English' : 'Language: English → Türkçe' }}</span>
                    </a>
                </div>
                <ul class="sidebar-nav">
                    @can('menu.dashboard')
                        <li class="nav-item">
                            <a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                                <i data-lucide="layout-dashboard" class="nav-icon"></i>
                                <span class="nav-text">{{ __('Gösterge Paneli') }}</span>
                            </a>
                        </li>
                    @endcan

                    @php
                        $dmsSidebarPendingApprovals = app(\App\Services\DashboardService::class)->getActionablePendingApprovalCount(auth()->user());
                        $dmsWorkspace = app(\App\Services\UserWorkspaceService::class)->getWorkspaceData(auth()->user());
                        $dmsPinnedFolders = $dmsWorkspace['pinned_folders'] ?? [];
                        $dmsRecentItems = $dmsWorkspace['recent_items'] ?? [];
                    @endphp
                    <li class="nav-item">
                        <a href="{{ route('approvals.index') }}" class="nav-link {{ request()->routeIs('approvals.*') ? 'active' : '' }}">
                            <i data-lucide="check-square" class="nav-icon"></i>
                            <span class="nav-text">{{ __('Onay Merkezim') }}</span>
                            @if ($dmsSidebarPendingApprovals > 0)
                                <span class="dms-sidebar-badge">{{ $dmsSidebarPendingApprovals }}</span>
                            @endif
                        </a>
                    </li>

                    {{-- SABİTLENEN KLASÖRLERİM (Kişisel Çalışma Masası) --}}
                    <li id="dmsSidebarPinnedWrap" class="nav-item" style="{{ empty($dmsPinnedFolders) ? 'display: none;' : '' }}">
                        <div class="nav-section" style="margin-top: 1.1rem; display: flex; align-items: center; justify-content: space-between; padding-right: 0.5rem;">
                            <span>{{ __('SABİTLENEN KLASÖRLER') }}</span>
                        </div>
                        <ul id="dmsSidebarPinnedList" style="list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 0.2rem;">
                            @foreach ($dmsPinnedFolders as $pf)
                                <li class="dms-sidebar-pin-item" data-pin-folder-id="{{ $pf['id'] }}">
                                    <a href="{{ $pf['url'] }}"
                                        class="nav-link {{ request()->is('folders/' . $pf['id']) ? 'active' : '' }}"
                                        style="padding-right: 28px; position: relative;"
                                        title="{{ $pf['parent_name'] ? ($pf['parent_name'] . ' › ' . $pf['name']) : $pf['name'] }}">
                                        <i data-lucide="pin" class="nav-icon" style="width: 15px; height: 15px; color: #f59e0b;"></i>
                                        <span class="nav-text" style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">{{ $pf['name'] }}</span>
                                    </a>
                                    <button type="button" class="dms-sidebar-unpin-btn dms-pin-folder-btn"
                                        data-folder-id="{{ $pf['id'] }}"
                                        data-folder-name="{{ $pf['name'] }}"
                                        title="{{ __('Sabitlemeyi Kaldır') }}">&times;</button>
                                </li>
                            @endforeach
                        </ul>
                    </li>

                    @canany(['menu.documents', 'menu.folders', 'menu.tasks', 'menu.tasks_archive'])
                        <li class="nav-section">{{ __('DOKÜMANLAR & SÜREÇLER') }}</li>
                    @endcanany

                    @can('menu.documents')
                        <li class="nav-item">
                            <a href="{{ route('documents.index') }}" class="nav-link {{ request()->routeIs('documents.index', 'documents.show') ? 'active' : '' }}">
                                <i data-lucide="folder-search" class="nav-icon"></i>
                                <span class="nav-text">{{ __('Tüm Belgeler') }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('documents.create') }}" class="nav-link {{ request()->routeIs('documents.create', 'documents.batch.*') ? 'active' : '' }}">
                                <i data-lucide="upload-cloud" class="nav-icon"></i>
                                <span class="nav-text">{{ __('Yeni Belge Yükle') }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('documents.calendar') }}" class="nav-link {{ request()->routeIs('documents.calendar') ? 'active' : '' }}">
                                <i data-lucide="calendar-range" class="nav-icon"></i>
                                <span class="nav-text">{{ __('Belge & Sözleşme Takvimi') }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('documents.master-list') }}" class="nav-link {{ request()->routeIs('documents.master-list*') ? 'active' : '' }}">
                                <i data-lucide="clipboard-check" class="nav-icon"></i>
                                <span class="nav-text">{{ __('ISO 10013 Ana Liste') }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('external-shares.index') }}" class="nav-link {{ request()->routeIs('external-shares.*') ? 'active' : '' }}">
                                <i data-lucide="share-2" class="nav-icon"></i>
                                <span class="nav-text">{{ __('Dış Paylaşım Merkezi') }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('external-requests.index') }}" class="nav-link {{ request()->routeIs('external-requests.*') ? 'active' : '' }}">
                                <i data-lucide="inbox" class="nav-icon"></i>
                                <span class="nav-text">{{ __('Belge Talep Merkezi') }}</span>
                            </a>
                        </li>
                    @endcan

                    @can('menu.folders')
                        <li class="nav-item">
                            <a href="{{ route('folders.index') }}" class="nav-link {{ request()->routeIs('folders.*') ? 'active' : '' }}">
                                <i data-lucide="folder-tree" class="nav-icon"></i>
                                <span class="nav-text">{{ __('Klasörler') }}</span>
                            </a>
                        </li>
                    @endcan

                    @canany(['menu.tasks', 'menu.tasks_archive'])
                        <li class="nav-item has-submenu">
                            <a href="#" class="nav-link nav-group-toggle {{ request()->routeIs('tasks.*') ? 'active open' : '' }}">
                                <i data-lucide="kanban" class="nav-icon"></i>
                                <span class="nav-text">{{ __('Süreçler') }}</span>
                                <i data-lucide="chevron-down" class="submenu-icon"></i>
                            </a>
                            <ul class="nav-submenu {{ request()->routeIs('tasks.*') ? 'open' : '' }}">
                                @can('menu.tasks')
                                    <li><a href="{{ route('tasks.index') }}" class="nav-link {{ request()->routeIs('tasks.index') ? 'active' : '' }}"><span class="nav-text">{{ __('Süreç Panosu') }}</span></a></li>
                                    <li><a href="{{ route('tasks.create') }}" class="nav-link {{ request()->routeIs('tasks.create') ? 'active' : '' }}"><span class="nav-text">{{ __('Yeni Süreç Başlat') }}</span></a></li>
                                @endcan
                                @can('menu.tasks_archive')
                                    <li><a href="{{ route('tasks.archive') }}" class="nav-link {{ request()->routeIs('tasks.archive') ? 'active' : '' }}"><span class="nav-text">{{ __('Süreç Arşivi') }}</span></a></li>
                                @endcan
                            </ul>
                        </li>
                    @endcanany

                    @canany(['menu.analytics', 'menu.users', 'menu.settings', 'menu.process_templates', 'menu.approval_templates'])
                        <li class="nav-section">{{ __('SİSTEM YÖNETİMİ') }}</li>

                        @can('menu.analytics')
                            <li class="nav-item">
                                <a href="{{ route('analytics.index') }}" class="nav-link nav-link-special {{ request()->routeIs('analytics.*') ? 'active' : '' }}">
                                    <i data-lucide="pie-chart" class="nav-icon"></i>
                                    <span class="nav-text">{{ __('Sistem Analitiği') }}</span>
                                </a>
                            </li>
                        @endcan

                        @canany(['menu.users', 'menu.user_groups'])
                            <li class="nav-item has-submenu">
                                <a href="#" class="nav-link nav-group-toggle {{ request()->routeIs('users.*', 'settings.user-groups.*') ? 'active open' : '' }}">
                                    <i data-lucide="users" class="nav-icon"></i>
                                    <span class="nav-text">{{ __('Kullanıcı İşlemleri') }}</span>
                                    <i data-lucide="chevron-down" class="submenu-icon"></i>
                                </a>
                                <ul class="nav-submenu {{ request()->routeIs('users.*', 'settings.user-groups.*') ? 'open' : '' }}">
                                    @can('menu.users')
                                        <li><a href="{{ route('users.index') }}" class="nav-link {{ request()->routeIs('users.index') ? 'active' : '' }}"><span class="nav-text">{{ __('Kullanıcı Listesi') }}</span></a></li>
                                        <li><a href="{{ route('users.onay_bekleyenler') }}" class="nav-link {{ request()->routeIs('users.onay_bekleyenler') ? 'active' : '' }}"><span class="nav-text">{{ __('Onay Bekleyenler') }}</span></a></li>
                                    @endcan
                                    @can('menu.user_groups')
                                        <li><a href="{{ route('settings.user-groups.index') }}" class="nav-link {{ request()->routeIs('settings.user-groups.*') ? 'active' : '' }}"><span class="nav-text">{{ __('Zorunlu Gruplar') }}</span></a></li>
                                    @endcan
                                </ul>
                            </li>
                        @endcanany

                        @can('menu.settings')
                            <li class="nav-item has-submenu">
                                @php
                                    $isSettingsActive = request()->routeIs('settings.*') || request()->routeIs('admin.*');
                                    $isUserGroup = request()->routeIs('settings.user-groups.*');
                                @endphp
                                <a href="#" class="nav-link nav-group-toggle {{ $isSettingsActive && !$isUserGroup ? 'active open' : '' }}">
                                    <i data-lucide="settings" class="nav-icon"></i>
                                    <span class="nav-text">{{ __('Sistem Ayarları') }}</span>
                                    <i data-lucide="chevron-down" class="submenu-icon"></i>
                                </a>
                                <ul class="nav-submenu {{ $isSettingsActive && !$isUserGroup ? 'open' : '' }}">
                                    <li><a href="{{ route('admin.departments.index') }}" class="nav-link {{ request()->routeIs('admin.departments.*') ? 'active' : '' }}"><i data-lucide="building-2" class="nav-icon" style="width: 14px;"></i> <span class="nav-text">{{ __('Tesis ve Departmanlar') }}</span></a></li>
                                    <li><a href="{{ route('admin.document-types.index') }}" class="nav-link {{ request()->routeIs('admin.document-types.*') ? 'active' : '' }}"><i data-lucide="file-type" class="nav-icon" style="width: 14px;"></i> <span class="nav-text">{{ __('Doküman Tipleri') }}</span></a></li>
                                    <li><a href="{{ route('admin.roles.index') }}" class="nav-link {{ request()->routeIs('admin.roles.*') ? 'active' : '' }}"><i data-lucide="shield" class="nav-icon" style="width: 14px;"></i> <span class="nav-text">{{ __('Roller ve Yetkiler') }}</span></a></li>
                                    <li><a href="{{ route('admin.settings.index') }}" class="nav-link {{ request()->routeIs('admin.settings.*') ? 'active' : '' }}"><i data-lucide="lock" class="nav-icon" style="width: 14px;"></i> <span class="nav-text">{{ __('Gizlilik Seviyeleri') }}</span></a></li>
                                    <li><a href="{{ route('admin.iso-standards.index') }}" class="nav-link {{ request()->routeIs('admin.iso-standards.*') ? 'active' : '' }}"><i data-lucide="award" class="nav-icon" style="width: 14px;"></i> <span class="nav-text">{{ __('ISO Standartları & Kurallar') }}</span></a></li>
                                    @can('menu.approval_templates')
                                        <li><a href="{{ route('admin.approval-templates.index') }}" class="nav-link {{ request()->routeIs('admin.approval-templates.*') ? 'active' : '' }}"><i data-lucide="git-merge" class="nav-icon" style="width: 14px;"></i> <span class="nav-text">{{ __('Onay Akışı Şablonları') }}</span></a></li>
                                    @endcan
                                    @if (auth()->user()->hasAnyRole(['Super Admin', 'Admin']))
                                        <li><a href="{{ route('admin.release-notes.index') }}" class="nav-link {{ request()->routeIs('admin.release-notes.*') ? 'active' : '' }}"><i data-lucide="sparkles" class="nav-icon" style="width: 14px;"></i> <span class="nav-text">{{ __('Sürüm Duyuruları') }}</span></a></li>
                                    @endif
                                    <li><a href="{{ route('settings.notifications') }}" class="nav-link {{ request()->routeIs('settings.notifications') ? 'active' : '' }}"><i data-lucide="bell" class="nav-icon" style="width: 14px;"></i> <span class="nav-text">{{ __('Otomatik Raporlar') }}</span></a></li>
                                    <li><a href="{{ route('settings.mail') }}" class="nav-link {{ request()->routeIs('settings.mail') ? 'active' : '' }}"><i data-lucide="mail" class="nav-icon" style="width: 14px;"></i> <span class="nav-text">{{ __('Mail Şablonları') }}</span></a></li>
                                    <li><a href="{{ route('settings.intents.index') }}" class="nav-link {{ request()->routeIs('settings.intents.*') ? 'active' : '' }}"><i data-lucide="bot" class="nav-icon" style="width: 14px;"></i> <span class="nav-text">{{ __('Asistan Eğitimi') }}</span></a></li>
                                    {{-- <li><a href="{{ route('settings.permissions') }}" class="nav-link {{ request()->routeIs('settings.permissions') ? 'active' : '' }}"><i data-lucide="server" class="nav-icon" style="width: 14px;"></i> <span class="nav-text" style="color:#f87171;">{{ __('Eski Matris (Legacy)') }}</span></a></li> --}}
                                </ul>
                            </li>
                        @endcan

                        @can('menu.process_templates')
                            <li class="nav-item">
                                <a href="{{ route('process-templates.index') }}" class="nav-link {{ request()->routeIs('process-templates.*') ? 'active' : '' }}">
                                    <i data-lucide="layout-template" class="nav-icon"></i>
                                    <span class="nav-text">{{ __('Süreç Şablonları') }}</span>
                                </a>
                            </li>
                        @endcan

                        @if (!auth()->user()->can('menu.settings') && auth()->user()->can('menu.approval_templates'))
                            <li class="nav-item">
                                <a href="{{ route('admin.approval-templates.index') }}" class="nav-link {{ request()->routeIs('admin.approval-templates.*') ? 'active' : '' }}">
                                    <i data-lucide="git-merge" class="nav-icon"></i>
                                    <span class="nav-text">{{ __('Onay Akışı Şablonları') }}</span>
                                </a>
                            </li>
                        @endif

                        @if (auth()->user()->hasAnyRole(['Super Admin', 'Admin']) || auth()->user()->hasAnyPermission(['document.manage_all', 'document.restore', 'document.force_delete']))
                            <li class="nav-item">
                                <a href="{{ route('trash.index') }}" class="nav-link {{ request()->routeIs('trash.*') ? 'active' : '' }}">
                                    <i data-lucide="trash-2" class="nav-icon"></i>
                                    <span class="nav-text">{{ __('Çöp Kutusu') }}</span>
                                </a>
                            </li>
                        @endif

                        @if (auth()->user()->hasRole('Super Admin'))
                            <li class="nav-item">
                                <a href="{{ route('system.logs.index') }}" class="nav-link {{ request()->routeIs('system.logs.index') ? 'active' : '' }}">
                                    <i data-lucide="shield-alert" class="nav-icon"></i>
                                    <span class="nav-text">{{ __('Kanıt ve Log Merkezi') }}</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('settings.permissions.explorer') }}" class="nav-link {{ request()->routeIs('settings.permissions.explorer') ? 'active' : '' }}">
                                    <i data-lucide="book-user" class="nav-icon"></i>
                                    <span class="nav-text">{{ __('Kullanıcı Yetki Röntgeni') }}</span>
                                </a>
                            </li>
                        @endif
                    @endcanany
                </ul>
            </aside>
        @endauth

        <main class="main-content">
            @auth
                <header class="topbar">
                    <div class="dms-topbar-left" style="display: flex; align-items: center; gap: 15px;">
                        <button type="button" id="sidebarToggleBtn" class="hamburger-btn" title="{{ __('Gösterge Panelini Aç/Kapat') }}">
                            <i data-lucide="menu" style="width: 24px; height: 24px;"></i>
                        </button>

                        <a href="{{ route('dashboard') }}" class="brand-logo" style="display: flex; align-items: center; gap: 8px; text-decoration: none; color: var(--primary-color); font-weight: 800; font-size: 1.2rem; letter-spacing: 0.5px; transition: opacity 0.2s; background: transparent !important; padding: 0 !important; margin: 0 !important;">
                            <i data-lucide="layers" style="width: 26px; height: 26px; color: var(--accent-color);"></i>
                            <span class="brand-text">KÖKSAN DMS</span>
                        </a>

                        <div class="search-bar-mini">
                            <button type="button" id="dmsTopbarSearchBtn" class="dms-topbar-search-btn" title="{{ __('Hızlı Arama ve Komut Paleti (Ctrl+K)') }}">
                                <i data-lucide="search" style="width: 15px; height: 15px; flex-shrink: 0;"></i>
                                <span class="dms-search-placeholder">{{ __('Belge, klasör veya sayfa ara...') }}</span>
                                <kbd>Ctrl+K</kbd>
                            </button>
                        </div>
                    </div>

                    <div class="header-actions flex-between" style="gap: 12px;">
                        {{-- Tema ve Neler Yeni? Kontrolleri --}}
                        <button type="button" id="dmsWhatsNewBtn" class="dms-topbar-icon-btn dms-wn-trigger-btn dms-mobile-hide" title="{{ __('Neler Yeni? — Sistem Yenilikleri') }}" style="display: none;">
                            <i data-lucide="sparkles" style="width: 17px; height: 17px;"></i>
                            <span id="dmsWhatsNewDot" class="dms-wn-unread-dot" aria-hidden="true"></span>
                        </button>
                        <button type="button" id="dmsDarkModeBtn" class="dms-topbar-icon-btn dms-mobile-hide" title="{{ __('Koyu Temaya Geç') }}">
                            <i data-lucide="moon" style="width: 18px; height: 18px;"></i>
                        </button>
                        {{-- ISO 10013:2021 İpuçları & Hızlı Rehber Menüsü --}}
                        <div class="iso10013-topbar-wrapper dms-mobile-hide" style="position: relative;">
                            <button type="button" id="iso10013TopbarBtn" title="{{ __('ISO 10013:2021 Rehberi ve İpuçları') }}"
                                style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 999px; border: 1px solid #bfdbfe; background: #eff6ff; color: #1e40af; font-size: 0.78rem; font-weight: 700; cursor: pointer;">
                                <i data-lucide="award" style="width: 15px; height: 15px;"></i>
                                <span class="dms-iso-btn-label">ISO 10013</span>
                            </button>
                            <div id="iso10013TopbarMenu" class="iso10013-topbar-menu">
                                <div style="font-size: 0.74rem; font-weight: 800; color: #1e3a8a; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 10px; padding-bottom: 8px; border-bottom: 1px solid #e2e8f0;">
                                    ISO 10013:2021 Uyum Yardımı
                                </div>
                                <label style="display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 8px; border-radius: 8px; background: #f8fafc; cursor: pointer; font-size: 0.83rem; font-weight: 600; color: #334155; margin-bottom: 8px;">
                                    <span>{{ __('Ekran İpuçlarını Göster') }}</span>
                                    <input type="checkbox" id="iso10013TipsToggle" checked style="width: 16px; height: 16px; cursor: pointer;">
                                </label>
                                <button type="button" onclick="openIso10013GuideModal()"
                                    style="width: 100%; display: flex; align-items: center; gap: 8px; padding: 8px 10px; border: none; background: transparent; border-radius: 7px; font-size: 0.83rem; font-weight: 600; color: #1e40af; cursor: pointer; text-align: left;">
                                    <i data-lucide="book-open-check" style="width: 15px;"></i>
                                    {{ __('Hızlı Başvuru Rehberi') }}
                                </button>
                                @can('menu.documents')
                                    <a href="{{ route('documents.master-list') }}"
                                        style="width: 100%; display: flex; align-items: center; gap: 8px; padding: 8px 10px; text-decoration: none; border-radius: 7px; font-size: 0.83rem; font-weight: 600; color: #334155;">
                                        <i data-lucide="clipboard-check" style="width: 15px; color: #16a34a;"></i>
                                        {{ __('Doküman Ana Listesi') }}
                                    </a>
                                @endcan
                            </div>
                        </div>

                        {{-- SON BAKTIKLARIM HIZLI MENÜSÜ --}}
                        <div class="dms-recent-wrapper dms-mobile-hide" style="position: relative;">
                            <button type="button" id="dmsRecentBtn" class="dms-topbar-icon-btn" title="{{ __('Son Baktıklarım') }}">
                                <i data-lucide="history" style="width: 18px; height: 18px;"></i>
                            </button>
                            <div id="dmsRecentDropdown" class="dms-recent-dropdown">
                                <div class="dms-recent-head">
                                    <span style="display: inline-flex; align-items: center; gap: 6px; font-weight: 800; font-size: 0.85rem;">
                                        <i data-lucide="history" style="width: 15px; height: 15px; color: var(--primary-color);"></i>
                                        {{ __('Son Baktıklarım') }}
                                    </span>
                                    @if (!empty($dmsRecentItems))
                                        <button type="button" id="dmsClearRecentBtn" class="dms-recent-clear-btn">
                                            {{ __('Temizle') }}
                                        </button>
                                    @endif
                                </div>
                                <div id="dmsRecentListBody" class="dms-recent-body">
                                    @forelse ($dmsRecentItems as $rec)
                                        <a href="{{ $rec['url'] }}" class="dms-recent-item">
                                            <div class="dms-recent-icon {{ $rec['type'] === 'folder' ? 'icon-folder' : 'icon-doc' }}">
                                                <i data-lucide="{{ $rec['type'] === 'folder' ? 'folder' : 'file-text' }}" style="width: 15px; height: 15px;"></i>
                                            </div>
                                            <div style="min-width: 0; flex: 1;">
                                                <div class="dms-recent-title">
                                                    @if (!empty($rec['code']))
                                                        <span class="dms-recent-code">{{ $rec['code'] }}</span>
                                                    @endif
                                                    <span>{{ $rec['title'] }}</span>
                                                </div>
                                                <div class="dms-recent-sub">
                                                    <span>{{ $rec['sub'] }}</span>
                                                    @if (!empty($rec['visited_human']))
                                                        <span>· {{ $rec['visited_human'] }}</span>
                                                    @endif
                                                </div>
                                            </div>
                                        </a>
                                    @empty
                                        <div class="dms-recent-empty">
                                            {{ __('Henüz gezdiğiniz bir belge veya klasör yok.') }}
                                        </div>
                                    @endforelse
                                </div>
                            </div>
                        </div>

                        <button type="button" id="openFavoritesBtn" class="notification-btn dms-mobile-hide" title="{{ __('Favorilerim') }}" style="background: none; border: none; cursor: pointer; display: flex; align-items: center; justify-content: center; width: 40px; height: 40px; border-radius: 50%; transition: background 0.2s;">
                            <i data-lucide="star" style="color: var(--warning-color); fill: rgba(245, 158, 11, 0.2);"></i>
                        </button>

                        <div class="notification-wrapper" style="position: relative;">
                            {{-- YENİ: ÇAN İKONU (Eğer okunmamış varsa has-unread class'ı alır) --}}
                            @php
                                $unreadCount = auth()->user()->unreadNotifications()->count();
                            @endphp
                            <button id="notificationBtn" class="notification-btn {{ $unreadCount > 0 ? 'has-unread' : '' }}" style="background: none; border: none; cursor: pointer; color: var(--text-color); position: relative; display: flex; align-items: center; justify-content: center; width: 40px; height: 40px; border-radius: 50%; transition: background 0.2s;">
                                <i data-lucide="bell"></i>
                                <span id="notification-badge" class="notification-badge" style="{{ $unreadCount == 0 ? 'display: none;' : '' }}">
                                    {{ $unreadCount }}
                                </span>
                            </button>

                            <div id="notificationDropdown" class="notification-dropdown glass-card">
                                <div class="dropdown-header flex-between">
                                    <h4 style="margin: 0; font-size: 1rem;">{{ __('Bildirimler') }}</h4>
                                    <form action="{{ route('notifications.mark-all-read') }}" method="POST">
                                        @csrf
                                        <button type="submit" class="text-primary" style="background: none; border: none; cursor: pointer; font-size: 0.8rem; color: var(--accent-color); font-weight: 500;">
                                            {{ __('Tümünü Okundu İşaretle') }}
                                        </button>
                                    </form>
                                </div>
                                <div class="dropdown-body">
                                    @forelse(auth()->user()->notifications()->limit(5)->get() as $notification)
                                        <a href="{{ route('notifications.read', $notification->id) }}" class="notification-item {{ is_null($notification->read_at) ? 'unread' : '' }}" style="text-decoration: none; color: inherit;">
                                            @php
                                                $iconStr = $notification->data['icon'] ?? 'info';
                                                $isLucide = preg_match('/^[a-z\-]+$/', $iconStr);
                                            @endphp
                                            <div class="notif-icon" style="display: flex; align-items: center; justify-content: center;">
                                                @if($isLucide)
                                                    <i data-lucide="{{ $iconStr }}"></i>
                                                @else
                                                    <span style="font-size: 1.2rem; line-height: 1;">{{ $iconStr }}</span>
                                                @endif
                                            </div>
                                            <div class="notification-content">
                                                <div class="notif-title">{{ __($notification->data['title'] ?? 'Bildirim') }}</div>
                                                <div class="notif-desc">{{ __($notification->data['message'] ?? '') }}</div>
                                                <div class="notif-time">{{ $notification->created_at->diffForHumans() }}</div>
                                            </div>
                                        </a>
                                    @empty
                                        <div class="text-center p-20 text-muted" style="padding: 20px;">
                                            <div style="display: flex; justify-content: center; margin-bottom: 10px;">
                                                <i data-lucide="mail-open" style="width: 32px; height: 32px; opacity: 0.5;"></i>
                                            </div>
                                            {{ __('Henüz bir bildiriminiz yok.') }}
                                        </div>
                                    @endforelse
                                </div>
                                <div class="dropdown-footer flex-between" style="padding: 12px 15px; border-top: 1px solid var(--border-color); background: var(--bg-color);">
                                    <a href="{{ route('notifications.history') }}" style="font-size: 0.85rem; color: var(--accent-color); font-weight: 600; text-decoration: none;">{{ __('Tümünü Gör') }}</a>
                                    <a href="{{ route('profile.notifications') }}" style="font-size: 0.85rem; color: var(--text-muted); text-decoration: none; display: flex; align-items: center; gap: 4px;">
                                        <i data-lucide="settings" style="width: 14px; height: 14px;"></i> {{ __('Ayarlar') }}
                                    </a>
                                </div>
                            </div>
                        </div>

                        <div class="lang-dropdown-container dms-mobile-hide" style="position: relative; display: inline-block;">
                            <button type="button" id="langDropdownBtn" style="background: transparent; border: 1px solid var(--border-color); border-radius: 8px; padding: 8px 12px; display: flex; align-items: center; gap: 8px; cursor: pointer; color: var(--text-color); transition: all 0.2s;">
                                <i data-lucide="globe" style="width: 18px; color: var(--primary-color);"></i>
                                <span style="font-weight: 500; font-size: 0.85rem; text-transform: uppercase;">{{ app()->getLocale() }}</span>
                                <i data-lucide="chevron-down" style="width: 14px; color: var(--text-muted);"></i>
                            </button>
                            <div id="langDropdownMenu" style="display: none; position: absolute; right: 0; top: 110%; background: #fff; min-width: 150px; border-radius: 10px; box-shadow: 0 10px 25px -5px rgba(0,0,0,0.1); border: 1px solid var(--border-color); z-index: 1000; overflow: hidden; transform: translateY(-10px); opacity: 0; transition: all 0.2s ease;">
                                <a href="{{ route('language.switch', 'tr') }}" style="display: flex; align-items: center; gap: 10px; padding: 12px 15px; text-decoration: none; color: var(--text-color); font-size: 0.9rem; transition: background 0.2s; {{ app()->getLocale() == 'tr' ? 'background: #f8fafc; font-weight: bold; color: var(--primary-color);' : '' }}">
                                    <span style="font-size: 1.1rem;">🇹🇷</span> Türkçe @if (app()->getLocale() == 'tr') <i data-lucide="check" style="width: 14px; margin-left: auto;"></i> @endif
                                </a>
                                <a href="{{ route('language.switch', 'en') }}" style="display: flex; align-items: center; gap: 10px; padding: 12px 15px; text-decoration: none; color: var(--text-color); font-size: 0.9rem; transition: background 0.2s; border-top: 1px solid #f1f5f9; {{ app()->getLocale() == 'en' ? 'background: #f8fafc; font-weight: bold; color: var(--primary-color);' : '' }}">
                                    <span style="font-size: 1.1rem;">🇬🇧</span> English @if (app()->getLocale() == 'en') <i data-lucide="check" style="width: 14px; margin-left: auto;"></i> @endif
                                </a>
                            </div>
                        </div>

                        <div class="user-dropdown-container relative-container" style="position: relative;">
                            <button id="userDropdownBtn" class="btn btn-outline-primary" style="border-radius: 30px; padding: 6px 16px; border-color: var(--border-color); background: var(--bg-color); display: inline-flex; align-items: center; gap: 4px;">
                                <i data-lucide="user-circle" style="width: 18px; height: 18px; color: var(--text-muted);"></i>
                                <span class="dms-user-name-label" style="font-weight: 600; margin: 0 4px;">{{ auth()->user()->name }}</span>
                                <i data-lucide="chevron-down" class="dms-user-chevron" style="width: 16px; height: 16px; color: var(--text-muted);"></i>
                            </button>
                            <div id="userDropdownMenu" class="dropdown-menu glass-card" style="display: none; position: absolute; top: 110%; right: 0; min-width: 220px; z-index: 1000; padding: 8px; border: 1px solid var(--border-color); border-radius: 12px;">
                                <a href="https://kys.koksan.com/merkezi_yonetim_sistemi/profile" target="_blank" style="display: flex; align-items: center; gap: 10px; padding: 12px; color: var(--text-color); text-decoration: none; border-bottom: 1px solid var(--border-color); border-radius: 6px; transition: background 0.2s;">
                                    <i data-lucide="user-cog" style="width: 18px; height: 18px;"></i> {{ __('Profilimi Düzenle (KYS)') }}
                                </a>
                                <a href="{{ route('profile.vault.security') }}" style="display: flex; align-items: center; gap: 10px; padding: 12px; color: var(--text-color); text-decoration: none; border-bottom: 1px solid var(--border-color); border-radius: 6px; transition: background 0.2s;">
                                    <i data-lucide="shield-alert" style="width: 18px; height: 18px; color: #dc2626;"></i> {{ __('Özel Kasa Şifresi Belirle') }}
                                </a>
                                <a href="{{ route('profile.show') }}" style="display: flex; align-items: center; gap: 10px; padding: 12px; color: var(--text-color); text-decoration: none; border-bottom: 1px solid var(--border-color); border-radius: 6px; transition: background 0.2s;">
                                    <i data-lucide="chart-area" style="width: 18px; height: 18px;"></i> {{ __('Performansımı İncele') }}
                                </a>
                                <a href="{{ route('profile.delegations') }}" style="display: flex; align-items: center; gap: 10px; padding: 12px; color: var(--text-color); text-decoration: none; border-bottom: 1px solid var(--border-color); border-radius: 6px; transition: background 0.2s;">
                                    <i data-lucide="users" style="width: 18px; height: 18px;"></i> {{ __('Vekalet İşlemleri') }}
                                </a>
                                <form action="{{ route('logout') }}" method="POST" style="margin: 0; padding-top: 8px;">
                                    @csrf
                                    <button type="submit" style="width: 100%; display: flex; align-items: center; gap: 10px; background: none; border: none; padding: 12px; color: var(--danger-color); cursor: pointer; font-size: 0.95rem; font-weight: 500; border-radius: 6px; transition: background 0.2s;">
                                        <i data-lucide="log-out" style="width: 18px; height: 18px;"></i> {{ __('Çıkış Yap') }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </header>

                {{-- AKTİF VEKALET UYARI ŞERİDİ --}}
                @php
                    $dmsActiveIncomingDels = auth()->user()->receivedDelegations()
                        ->with('delegator:id,name')
                        ->where('is_active', true)
                        ->where('start_date', '<=', now())
                        ->where('end_date', '>=', now())
                        ->whereHas('delegator', fn ($q) => $q->where('is_active', true)->whereNull('deleted_at'))
                        ->get();
                @endphp
                @if ($dmsActiveIncomingDels->isNotEmpty())
                    <div class="dms-delegation-banner">
                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <span>🤝</span>
                            <span>
                                {{ __('Aktif Vekalet:') }}
                                @foreach ($dmsActiveIncomingDels as $incDel)
                                    <strong>{{ $incDel->delegator?->name }}</strong>
                                    <span style="font-weight: 500; opacity: 0.85;">({{ $incDel->end_date->format('d.m.Y H:i') }}’e kadar)</span>@if (!$loop->last), @endif
                                @endforeach
                                {{ __('adına vekaleten onay ve belge işlemi yapabilirsiniz.') }}
                            </span>
                        </div>
                        <a href="{{ route('profile.delegations') }}">{{ __('Vekaletlerim →') }}</a>
                    </div>
                @endif
            @endauth

            <section class="content-area">
                @auth
                    @php
                        $curRoute = \Illuminate\Support\Facades\Route::currentRouteName() ?? '';
                        $crumbMap = [
                            'approvals.index'              => [['Onay Merkezim', null]],
                            'documents.index'              => [['Doküman Yönetimi', null], ['Tüm Belgeler', null]],
                            'documents.create'             => [['Tüm Belgeler', route('documents.index')], ['Yeni Belge / Revizyon Yükle', null]],
                            'documents.show'               => [['Tüm Belgeler', route('documents.index')], ['Belge Detayı', null]],
                            'documents.edit'               => [['Tüm Belgeler', route('documents.index')], ['Belge Düzenle', null]],
                            'documents.master-list'        => [['Tüm Belgeler', route('documents.index')], ['Doküman Ana Listesi (ISO 10013)', null]],
                            'documents.calendar'           => [['Tüm Belgeler', route('documents.index')], ['Belge ve Sözleşme Takvimi', null]],
                            'folders.index'                => [['Klasör Ağacı', null]],
                            'folders.show'                 => [['Klasör Ağacı', route('folders.index')], ['Klasör İçeriği', null]],
                            'folders.create'               => [['Klasör Ağacı', route('folders.index')], ['Yeni Klasör', null]],
                            'folders.edit'                 => [['Klasör Ağacı', route('folders.index')], ['Klasör Düzenle', null]],
                            'tasks.index'                  => [['Görevler ve Süreçler', null]],
                            'tasks.create'                 => [['Görevler ve Süreçler', route('tasks.index')], ['Yeni Görev', null]],
                            'tasks.show'                   => [['Görevler ve Süreçler', route('tasks.index')], ['Görev Detayı', null]],
                            'tasks.archive'                => [['Görevler ve Süreçler', route('tasks.index')], ['Süreç Arşivi', null]],
                            'analytics.index'              => [['Sistem Yönetimi', null], ['Sistem Analitiği', null]],
                            'users.index'                  => [['Sistem Yönetimi', null], ['Kullanıcı Listesi', null]],
                            'users.create'                 => [['Kullanıcı Listesi', route('users.index')], ['Yeni Personel Ekle', null]],
                            'users.edit'                   => [['Kullanıcı Listesi', route('users.index')], ['Kullanıcıyı Düzenle', null]],
                            'users.onay_bekleyenler'       => [['Kullanıcı Listesi', route('users.index')], ['Onay Bekleyenler', null]],
                            'admin.departments.index'      => [['Sistem Ayarları', null], ['Tesis ve Departmanlar', null]],
                            'admin.document-types.index'   => [['Sistem Ayarları', null], ['Doküman Tipleri ve Formlar', null]],
                            'admin.roles.index'            => [['Sistem Ayarları', null], ['Roller ve Yetkiler', null]],
                            'admin.roles.edit'             => [['Roller ve Yetkiler', route('admin.roles.index')], ['Rol Matrisi Düzenle', null]],
                            'admin.settings.index'         => [['Sistem Ayarları', null], ['Gizlilik Seviyeleri', null]],
                            'admin.iso-standards.index'    => [['Sistem Ayarları', null], ['ISO Standartları & Kurallar', null]],
                            'admin.approval-templates.index' => [['Sistem Ayarları', null], ['Onay Akışı Şablonları', null]],
                            'admin.release-notes.index'    => [['Sistem Ayarları', null], ['Sürüm Duyuruları', null]],
                            'settings.notifications'       => [['Sistem Ayarları', null], ['Otomatik Raporlar', null]],
                            'settings.mail'                => [['Sistem Ayarları', null], ['Mail Şablonları', null]],
                            'settings.user-groups.index'   => [['Sistem Yönetimi', null], ['Zorunlu Kullanıcı Grupları', null]],
                            'settings.permissions.explorer' => [['Sistem Yönetimi', null], ['Kullanıcı Yetki Röntgeni', null]],
                            'system.logs.index'            => [['Sistem Yönetimi', null], ['Global Kanıt ve Log Merkezi', null]],
                            'profile.delegations'          => [['Profilim', null], ['Vekalet Yönetimi', null]],
                            'profile.show'                 => [['Profilim', null], ['Performans Özeti', null]],
                            'trash.index'                  => [['Sistem Yönetimi', null], ['Çöp Kutusu', null]],
                            'external-shares.index'        => [['Tüm Belgeler', route('documents.index')], ['Dış Paylaşımlar', null]],
                            'external-requests.index'      => [['Tüm Belgeler', route('documents.index')], ['Dış Belge Talepleri', null]],
                        ];
                        $activeCrumbs = $crumbMap[$curRoute] ?? null;
                    @endphp
                    @if ($activeCrumbs)
                        <nav class="dms-breadcrumb-bar" aria-label="Gezinme Yolu">
                            <a href="{{ route('dashboard') }}">{{ __('Ana Ekran') }}</a>
                            @foreach ($activeCrumbs as $crumb)
                                <span class="dms-breadcrumb-sep">›</span>
                                @if (!empty($crumb[1]) && !$loop->last)
                                    <a href="{{ $crumb[1] }}">{{ __($crumb[0]) }}</a>
                                @else
                                    <span class="dms-breadcrumb-current">{{ __($crumb[0]) }}</span>
                                @endif
                            @endforeach
                        </nav>
                    @endif
                @endauth
                @yield('content')
            </section>
        </main>
    </div>

    @auth
        <div class="favorites-overlay" id="favOverlay"></div>
        <div class="favorites-drawer" id="favDrawer">
            <div class="drawer-header">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <h3 style="margin:0; font-size:1.1rem; display:flex; align-items:center; gap:8px;">
                        <i data-lucide="star" style="fill: var(--warning-color); color: var(--warning-color);"></i>
                        {{ __('Favorilerim') }}
                    </h3>
                    <button type="button" id="closeFavoritesBtn" style="background:none; border:none; cursor:pointer; color:var(--text-muted); padding: 5px;">
                        <i data-lucide="x"></i>
                    </button>
                </div>
                <div style="display: flex; gap: 10px; margin-top: 15px;">
                    <a href="{{ route('documents.index') }}" class="btn btn-sm btn-primary" style="flex: 1; display: flex; justify-content: center; align-items: center; gap: 6px; text-decoration: none; border-radius: 8px;">
                        <i data-lucide="plus-circle" style="width: 16px;"></i> {{ __('Yeni Ekle') }}
                    </a>
                    <button type="button" id="editFavoritesBtn" class="btn btn-sm btn-outline-secondary" style="flex: 1; display: flex; justify-content: center; align-items: center; gap: 6px; border-radius: 8px; transition: all 0.2s;">
                        <i data-lucide="settings-2" style="width: 16px;"></i> <span>{{ __('Düzenle') }}</span>
                    </button>
                </div>
                <div style="position: relative; margin-top: 15px;">
                    <i data-lucide="search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); width: 16px; color: var(--text-muted);"></i>
                    <input type="text" id="drawerFavSearch" placeholder="{{ __('Favorilerde ara...') }}" style="width: 100%; padding: 10px 35px; border-radius: 8px; border: 1px solid var(--border-color); background: #fff; outline: none; font-size: 0.9rem;">
                    <i data-lucide="loader" id="drawerFavSpinner" class="spin" style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); width: 16px; color: var(--warning-color); display: none;"></i>
                </div>
            </div>
            <div class="drawer-body custom-scrollbar" id="favDrawerBody">
                <div style="display:flex; justify-content:center; padding: 40px; color: var(--warning-color);">
                    <i data-lucide="loader" class="spin"></i>
                </div>
            </div>
        </div>
    @endauth

    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            lucide.createIcons();
            const sidebarToggleBtn = document.getElementById('sidebarToggleBtn');

            if (sidebarToggleBtn) {
                sidebarToggleBtn.addEventListener('click', function() {
                    if (window.innerWidth <= 1024) {
                        document.documentElement.classList.toggle('mobile-sidebar-open');
                    } else {
                        document.documentElement.classList.toggle('sidebar-collapsed');
                        const isNowCollapsed = document.documentElement.classList.contains('sidebar-collapsed');
                        localStorage.setItem('sidebarCollapsed', isNowCollapsed);
                    }
                });
            }

            @auth
            const langBtn = document.getElementById('langDropdownBtn');
            const langMenu = document.getElementById('langDropdownMenu');

            if (langBtn && langMenu) {
                langBtn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    const isVisible = langMenu.style.display === 'block';

                    if (!isVisible) {
                        langMenu.style.display = 'block';
                        setTimeout(() => {
                            langMenu.style.transform = 'translateY(0)';
                            langMenu.style.opacity = '1';
                        }, 10);
                    } else {
                        langMenu.style.transform = 'translateY(-10px)';
                        langMenu.style.opacity = '0';
                        setTimeout(() => {
                            langMenu.style.display = 'none';
                        }, 200);
                    }
                });
            }

            const userBtn = document.getElementById('userDropdownBtn');
            const userMenu = document.getElementById('userDropdownMenu');

            if (userBtn && userMenu) {
                userBtn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    userMenu.style.display = (userMenu.style.display === 'none' || userMenu.style.display === '') ? 'block' : 'none';
                });
            }

            const notifBtn = document.getElementById('notificationBtn');
            const notifDropdown = document.getElementById('notificationDropdown');

            if (notifBtn && notifDropdown) {
                notifBtn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    notifDropdown.classList.toggle('show');
                    
                    // YENİ EKLENDİ: Menü açıldığında dikkati dağıtmaması için animasyonu durdur
                    if (notifDropdown.classList.contains('show')) {
                        notifBtn.classList.remove('has-unread');
                    } else {
                        // Menü kapanınca, eğer hala okunmamış bildirim varsa animasyonu geri getir
                        const badge = document.getElementById('notification-badge');
                        if (badge && badge.style.display !== 'none' && parseInt(badge.innerText) > 0) {
                            notifBtn.classList.add('has-unread');
                        }
                    }
                });
            }

            window.addEventListener('click', function(e) {
                if (langMenu && !langMenu.contains(e.target)) {
                    langMenu.style.transform = 'translateY(-10px)';
                    langMenu.style.opacity = '0';
                    setTimeout(() => {
                        langMenu.style.display = 'none';
                    }, 200);
                }
                if (userMenu) userMenu.style.display = 'none';
                
                if (notifDropdown && notifDropdown.classList.contains('show') && !notifDropdown.contains(e.target)) {
                    notifDropdown.classList.remove('show');
                    // Dışarı tıklanıp menü kapandığında okunmamış varsa animasyonu geri başlat
                    const badge = document.getElementById('notification-badge');
                    if (badge && badge.style.display !== 'none' && parseInt(badge.innerText) > 0) {
                        notifBtn.classList.add('has-unread');
                    }
                }
            });

            const badge = document.getElementById('notification-badge');
            if (badge && notifBtn) {
                let currentCount = parseInt(badge.innerText) || 0;
                setInterval(() => {
                    fetch('{{ route('notifications.check') }}', {
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'application/json'
                            }
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.count > 0) {
                                badge.innerText = data.count;
                                badge.style.display = 'flex';
                                if (data.count > currentCount) {
                                    badge.classList.add('pulse-badge-animation');
                                }
                                // YENİ EKLENDİ: Arkada yeni bildirim gelirse çanı tekrar sallandır
                                if (!notifDropdown.classList.contains('show')) {
                                    notifBtn.classList.add('has-unread'); 
                                }
                            } else {
                                badge.style.display = 'none';
                                notifBtn.classList.remove('has-unread');
                            }
                            currentCount = data.count;
                        }).catch(e => {});
                }, 30000);
            }

            const openFavBtn = document.getElementById('openFavoritesBtn');
            const closeFavBtn = document.getElementById('closeFavoritesBtn');
            const favDrawer = document.getElementById('favDrawer');
            const favOverlay = document.getElementById('favOverlay');
            const favDrawerBody = document.getElementById('favDrawerBody');
            const drawerSearchInput = document.getElementById('drawerFavSearch');
            const drawerSearchSpinner = document.getElementById('drawerFavSpinner');
            const editFavBtn = document.getElementById('editFavoritesBtn');

            let drawerDebounceTimer;
            let isFavEditMode = false;

            if (openFavBtn && favDrawer) {
                async function fetchDrawerFavorites(query = '') {
                    if (drawerSearchSpinner) drawerSearchSpinner.style.display = 'block';
                    favDrawerBody.style.opacity = '0.5';

                    try {
                        const url = new URL('{{ route('favorites.sidebar') }}');
                        if (query) url.searchParams.set('fav_search', query);

                        const response = await fetch(url, {
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'text/html'
                            }
                        });

                        if (!response.ok) throw new Error('Hata');

                        const html = await response.text();
                        favDrawerBody.innerHTML = html;
                        lucide.createIcons();
                        attachFavToggleEvent();
                    } catch (error) {
                        favDrawerBody.innerHTML = '<div style="text-align: center; padding: 30px; color: var(--danger-color);">{{ __('Favoriler yüklenirken bir hata oluştu.') }}</div>';
                    } finally {
                        if (drawerSearchSpinner) drawerSearchSpinner.style.display = 'none';
                        favDrawerBody.style.opacity = '1';
                    }
                }

                openFavBtn.addEventListener('click', function() {
                    favOverlay.classList.add('show');
                    favDrawer.classList.add('open');

                    if (drawerSearchInput) drawerSearchInput.value = '';

                    isFavEditMode = false;
                    favDrawerBody.classList.remove('edit-mode-active');
                    if (editFavBtn) {
                        editFavBtn.innerHTML = '<i data-lucide="settings-2" style="width: 16px;"></i> <span>{{ __('Düzenle') }}</span>';
                        editFavBtn.style.borderColor = 'var(--border-color)';
                        editFavBtn.style.background = 'transparent';
                    }

                    fetchDrawerFavorites();
                });

                const closeDrawer = () => {
                    favOverlay.classList.remove('show');
                    favDrawer.classList.remove('open');
                };
                closeFavBtn.addEventListener('click', closeDrawer);
                favOverlay.addEventListener('click', closeDrawer);

                if (drawerSearchInput) {
                    drawerSearchInput.addEventListener('input', function() {
                        clearTimeout(drawerDebounceTimer);
                        if (drawerSearchSpinner) drawerSearchSpinner.style.display = 'block';

                        drawerDebounceTimer = setTimeout(() => {
                            fetchDrawerFavorites(this.value);
                        }, 400);
                    });
                }

                if (editFavBtn) {
                    editFavBtn.addEventListener('click', function() {
                        isFavEditMode = !isFavEditMode;
                        if (isFavEditMode) {
                            favDrawerBody.classList.add('edit-mode-active');
                            this.innerHTML = '<i data-lucide="check" style="width: 16px; color: var(--success-color);"></i> <span style="color: var(--success-color); font-weight: 600;">{{ __('Tamamla') }}</span>';
                            this.style.borderColor = 'var(--success-color)';
                            this.style.background = '#f0fdf4';
                        } else {
                            favDrawerBody.classList.remove('edit-mode-active');
                            this.innerHTML = '<i data-lucide="settings-2" style="width: 16px;"></i> <span>{{ __('Düzenle') }}</span>';
                            this.style.borderColor = 'var(--border-color)';
                            this.style.background = 'transparent';
                        }
                        lucide.createIcons();
                    });
                }

                function attachFavToggleEvent() {
                    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

                    favDrawerBody.querySelectorAll('.toggle-fav-btn').forEach(btn => {
                        btn.addEventListener('click', async function(e) {
                            e.preventDefault();
                            const docId = this.getAttribute('data-id');
                            const liElement = this.closest('li');

                            try {
                                const response = await fetch(`{{ url('/documents') }}/${docId}/favorite`, {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'X-CSRF-TOKEN': csrfToken,
                                        'Accept': 'application/json'
                                    }
                                });
                                const data = await response.json();
                                if (!response.ok) throw new Error(data.message);

                                if (!data.is_favorited && liElement) {
                                    liElement.style.opacity = '0';
                                    setTimeout(() => liElement.remove(), 200);

                                    const dashRow = document.querySelector(`.content-area .toggle-fav-btn[data-id="${docId}"]`);
                                    if (dashRow && window.location.pathname.includes('dashboard')) {
                                        dashRow.closest('li').style.display = 'none';
                                    }
                                }
                            } catch (error) {
                                console.error('{{ __('İşlem başarısız:') }}', error);
                            }
                        });
                    });

                    favDrawerBody.addEventListener('click', function(e) {
                        const noteDisplay = e.target.closest('.note-display-box');
                        const noteAddBtn = e.target.closest('.note-add-btn');

                        if (noteDisplay || noteAddBtn) {
                            const wrapper = e.target.closest('.fav-note-wrapper');
                            const inputBox = wrapper.querySelector('.note-input-box');
                            const input = wrapper.querySelector('.fav-note-input');

                            if (noteDisplay) noteDisplay.style.display = 'none';
                            if (noteAddBtn) noteAddBtn.style.display = 'none';
                            inputBox.style.display = 'block';
                            input.focus();

                            input.onblur = () => saveNote(wrapper, input);
                            input.onkeydown = (event) => {
                                if (event.key === 'Enter') {
                                    event.preventDefault();
                                    input.blur();
                                }
                            };
                        }
                    });

                    async function saveNote(wrapper, input) {
                        const docId = wrapper.getAttribute('data-id');
                        const newNote = input.value.trim();
                        const noteDisplay = wrapper.querySelector('.note-display-box');
                        const noteText = wrapper.querySelector('.note-text');
                        const noteAddBtn = wrapper.querySelector('.note-add-btn');
                        const inputBox = wrapper.querySelector('.note-input-box');
                        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

                        try {
                            const response = await fetch(`{{ url('/documents') }}/${docId}/favorite-note`, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': csrfToken,
                                    'Accept': 'application/json'
                                },
                                body: JSON.stringify({ note: newNote })
                            });

                            if (!response.ok) throw new Error('{{ __('Not kaydedilemedi') }}');

                            if (newNote === '') {
                                noteDisplay.style.display = 'none';
                                noteAddBtn.style.display = 'inline-flex';
                            } else {
                                noteText.textContent = newNote;
                                noteDisplay.style.display = 'flex';
                                noteAddBtn.style.display = 'none';
                            }
                            inputBox.style.display = 'none';

                        } catch (error) {
                            console.error('{{ __('İşlem başarısız:') }}', error);
                            alert('{{ __('Not kaydedilirken bir sorun oluştu.') }}');
                        }
                    }
                }
            }
            @endauth

            const groupToggles = document.querySelectorAll('.nav-group-toggle');
            groupToggles.forEach(toggle => {
                toggle.addEventListener('click', function(e) {
                    e.preventDefault(); 
                    const parentLi = this.parentElement;
                    const submenu = parentLi.querySelector('.nav-submenu');
                    const isOpen = submenu.classList.contains('open');

                    if (isOpen) {
                        submenu.classList.remove('open');
                        this.classList.remove('open');
                    } else {
                        submenu.classList.add('open');
                        this.classList.add('open');
                    }
                });
            });

            // --- ISO 10013:2021 POPOVER, TOGGLE & REHBER SİSTEMİ ---
            const isoPopover = document.getElementById('iso10013Popover');
            const isoTopBtn = document.getElementById('iso10013TopbarBtn');
            const isoTopMenu = document.getElementById('iso10013TopbarMenu');
            const isoTipsToggle = document.getElementById('iso10013TipsToggle');

            if (isoTipsToggle) {
                isoTipsToggle.checked = localStorage.getItem('iso10013TipsEnabled') !== 'false';
                isoTipsToggle.addEventListener('change', function () {
                    const enabled = this.checked;
                    localStorage.setItem('iso10013TipsEnabled', enabled ? 'true' : 'false');
                    document.documentElement.classList.toggle('iso10013-tips-hidden', !enabled);
                    if (!enabled && isoPopover) isoPopover.style.display = 'none';
                });
            }

            if (isoTopBtn && isoTopMenu) {
                isoTopBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    isoTopMenu.classList.toggle('show');
                });
            }

            let activeIsoTrigger = null;

            function showIsoPopover(trigger) {
                if (!isoPopover) return;
                document.getElementById('iso10013PopClause').textContent = trigger.getAttribute('data-iso-clause') || 'ISO 10013:2021';
                document.getElementById('iso10013PopTitle').textContent = trigger.getAttribute('data-iso-title') || '';
                document.getElementById('iso10013PopBody').textContent = trigger.getAttribute('data-iso-body') || '';

                isoPopover.style.display = 'block';
                const rect = trigger.getBoundingClientRect();
                const popRect = isoPopover.getBoundingClientRect();

                let top = rect.bottom + 8;
                if (top + popRect.height > window.innerHeight - 12) {
                    top = Math.max(12, rect.top - popRect.height - 8);
                }

                let left = rect.left;
                if (left + popRect.width > window.innerWidth - 12) {
                    left = Math.max(12, window.innerWidth - popRect.width - 12);
                }

                isoPopover.style.top = top + 'px';
                isoPopover.style.left = left + 'px';
                activeIsoTrigger = trigger;
            }

            document.addEventListener('click', function (e) {
                const trigger = e.target.closest('.iso10013-tip-trigger');
                if (trigger) {
                    e.preventDefault();
                    e.stopPropagation();
                    if (activeIsoTrigger === trigger && isoPopover && isoPopover.style.display === 'block') {
                        isoPopover.style.display = 'none';
                        activeIsoTrigger = null;
                    } else {
                        showIsoPopover(trigger);
                    }
                    return;
                }

                if (isoPopover && !isoPopover.contains(e.target)) {
                    isoPopover.style.display = 'none';
                    activeIsoTrigger = null;
                }
                if (isoTopMenu && isoTopBtn && !isoTopMenu.contains(e.target) && !isoTopBtn.contains(e.target)) {
                    isoTopMenu.classList.remove('show');
                }
            });

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') {
                    if (isoPopover) isoPopover.style.display = 'none';
                    const guideModal = document.getElementById('iso10013GuideModal');
                    if (guideModal) guideModal.style.display = 'none';
                    if (isoTopMenu) isoTopMenu.classList.remove('show');
                }
            });

            window.openIso10013GuideModal = function () {
                if (isoPopover) isoPopover.style.display = 'none';
                if (isoTopMenu) isoTopMenu.classList.remove('show');
                const modal = document.getElementById('iso10013GuideModal');
                if (modal) {
                    modal.style.display = 'flex';
                    if (window.lucide) window.lucide.createIcons();
                }
            };
        });
    </script>

    {{-- GLOBAL ISO 10013:2021 POPOVER KUTUSU --}}
    <div id="iso10013Popover" role="dialog" aria-live="polite">
        <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 6px;">
            <span id="iso10013PopClause" style="font-size: 0.72rem; font-weight: 800; color: #1d4ed8; background: #eff6ff; padding: 2px 8px; border-radius: 999px;"></span>
            <button type="button" onclick="document.getElementById('iso10013Popover').style.display='none'"
                style="background: none; border: none; font-size: 1.15rem; line-height: 1; color: #64748b; cursor: pointer;">&times;</button>
        </div>
        <div id="iso10013PopTitle" style="font-weight: 700; font-size: 0.88rem; color: #0f172a; margin-bottom: 6px;"></div>
        <div id="iso10013PopBody" style="font-size: 0.81rem; color: #334155; line-height: 1.5; margin-bottom: 10px;"></div>
        <div style="display: flex; justify-content: flex-end; border-top: 1px solid #f1f5f9; padding-top: 8px;">
            <button type="button" onclick="openIso10013GuideModal()"
                style="background: none; border: none; color: #1d4ed8; font-size: 0.78rem; font-weight: 700; cursor: pointer; padding: 0;">
                {{ __('ISO 10013 Tam Rehberi Aç →') }}
            </button>
        </div>
    </div>

    {{-- GLOBAL ISO 10013:2021 HIZLI BAŞVURU REHBERİ MODALI --}}
    @auth
        <div id="iso10013GuideModal"
            style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.65); z-index: 10040; justify-content: center; align-items: center; padding: 20px; backdrop-filter: blur(3px);"
            onclick="if (event.target === this) this.style.display='none';">
            <div style="background: #fff; border-radius: 14px; width: 100%; max-width: 880px; max-height: 88vh; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.35);">
                <div style="padding: 18px 24px; background: #1e3a8a; color: #fff; display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                    <div>
                        <h3 style="margin: 0; font-size: 1.15rem; display: flex; align-items: center; gap: 8px;">
                            <i data-lucide="award" style="width: 20px;"></i>
                            ISO 10013:2021 — Dokümante Edilmiş Bilgi Uyum Rehberi
                        </h3>
                        <div style="font-size: 0.8rem; opacity: 0.88; margin-top: 3px;">
                            ISO 9001:2015 Madde 7.5 ile birebir uyumlu KÖKSAN DMS standart referansı
                        </div>
                    </div>
                    <button type="button" onclick="document.getElementById('iso10013GuideModal').style.display='none'"
                        style="background: rgba(255,255,255,0.15); border: none; color: #fff; width: 32px; height: 32px; border-radius: 8px; font-size: 1.3rem; cursor: pointer;">&times;</button>
                </div>
                <div style="padding: 20px 24px; overflow-y: auto; display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 14px; background: #f8fafc;">
                    @foreach (config('iso10013.clauses', []) as $cl)
                        <div style="background: #fff; border: 1px solid #e2e8f0; border-left: 4px solid #2563eb; border-radius: 10px; padding: 14px 16px;">
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 6px;">
                                <strong style="font-size: 0.9rem; color: #0f172a;">{{ $cl['title'] }}</strong>
                                <span style="font-size: 0.72rem; font-weight: 800; background: #eff6ff; color: #1d4ed8; padding: 2px 8px; border-radius: 999px; white-space: nowrap;">
                                    {{ $cl['clause'] }}
                                </span>
                            </div>
                            <p style="margin: 0 0 8px 0; font-size: 0.82rem; color: #334155; line-height: 1.48;">{{ $cl['summary'] }}</p>
                            <div style="font-size: 0.76rem; color: #0f766e; background: #f0fdfa; border: 1px solid #ccfbf1; padding: 6px 8px; border-radius: 6px;">
                                <strong>KÖKSAN DMS Karşılığı:</strong> {{ $cl['dms_mapping'] }}
                            </div>
                        </div>
                    @endforeach
                </div>
                <div style="padding: 12px 24px; background: #fff; border-top: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
                    <span style="font-size: 0.78rem; color: #64748b;">Üst menüdeki "ISO 10013" butonundan ekran ipuçlarını dilediğiniz zaman açıp kapatabilirsiniz.</span>
                    <div style="display: flex; gap: 8px;">
                        @can('menu.documents')
                            <a href="{{ route('documents.master-list') }}" class="btn btn-sm btn-outline-primary">
                                {{ __('Doküman Ana Listesini Aç') }}
                            </a>
                        @endcan
                        <button type="button" class="btn btn-sm btn-primary" onclick="document.getElementById('iso10013GuideModal').style.display='none'">
                            {{ __('Kapat') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>

        {{-- MOBİL ÇEKMECE ARKAPLANI --}}
        <div id="dmsMobileBackdrop" class="dms-mobile-backdrop"></div>

        {{-- GLOBAL KOMUT PALETİ & HIZLI ARAMA (CTRL+K) --}}
        <div id="dmsCmdOverlay" class="dms-cmd-overlay" role="dialog" aria-modal="true" aria-label="{{ __('Hızlı Arama') }}">
            <div class="dms-cmd-box">
                <div class="dms-cmd-input-wrap">
                    <i data-lucide="search" style="width: 19px; color: #64748b; flex-shrink: 0;"></i>
                    <input type="text" id="dmsCmdInput" class="dms-cmd-input"
                        placeholder="{{ __('Belge kodu, başlık, klasör veya sayfa adı yazın...') }}" autocomplete="off">
                    <button type="button" onclick="document.getElementById('dmsCmdOverlay').classList.remove('open')"
                        style="background: #f1f5f9; border: 1px solid #cbd5e1; color: #64748b; border-radius: 6px; padding: 2px 8px; font-size: 0.72rem; font-weight: 700; cursor: pointer;">ESC</button>
                </div>
                <div id="dmsCmdResults" class="dms-cmd-results"></div>
                <div class="dms-cmd-footer">
                    <span>↑↓ {{ __('Gezin') }} · ↵ {{ __('Aç') }} · ESC {{ __('Kapat') }}</span>
                    <span>{{ __('Yalnızca yetkili kayıtlar gösterilir') }}</span>
                </div>
            </div>
        </div>

        {{-- BELGE HIZLI ÖNİZLEME YAN ÇEKMECESİ --}}
        <div id="dmsQuickPreviewOverlay" class="dms-qp-overlay"></div>
        <aside id="dmsQuickPreviewDrawer" class="dms-qp-drawer" aria-label="{{ __('Hızlı Belge Önizleme') }}">
            <div style="padding: 16px 20px; border-bottom: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between; gap: 10px;">
                <h3 id="dmsQpTitle" style="margin: 0; font-size: 1rem; font-weight: 700; color: var(--text-color); overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                    {{ __('Belge Önizleme') }}
                </h3>
                <button type="button" onclick="closeDocumentQuickPreview()"
                    style="background: none; border: none; font-size: 1.5rem; color: #64748b; cursor: pointer; line-height: 1;">&times;</button>
            </div>
            <div id="dmsQpBody" style="padding: 18px 20px; overflow-y: auto; flex: 1;"></div>
            <div id="dmsQpFooter" style="padding: 14px 20px; border-top: 1px solid var(--border-color); display: flex; gap: 8px; flex-wrap: wrap;"></div>
        </aside>

        {{-- TOAST BİLDİRİM YIĞINI --}}
        <div id="dmsToastStack" class="dms-toast-stack" aria-live="polite"></div>

        {{-- KURUMSAL ONAY MODALI --}}
        <div id="dmsConfirmOverlay" class="dms-confirm-overlay" role="dialog" aria-modal="true">
            <div class="dms-confirm-box">
                <h3 id="dmsConfirmTitle" style="margin: 0 0 8px 0; font-size: 1.1rem; font-weight: 700; color: var(--text-color);"></h3>
                <p id="dmsConfirmMessage" style="margin: 0 0 20px 0; font-size: 0.9rem; color: var(--text-muted); line-height: 1.5;"></p>
                <div style="display: flex; justify-content: flex-end; gap: 8px;">
                    <button type="button" id="dmsConfirmCancelBtn" class="btn btn-outline-secondary">{{ __('Vazgeç') }}</button>
                    <button type="button" id="dmsConfirmOkBtn" class="btn btn-primary">{{ __('Onayla') }}</button>
                </div>
            </div>
        </div>

        {{-- NELER YENİ? (SÜRÜM DUYURULARI) MODALI --}}
        <div id="dmsWhatsNewModal" class="dms-wn-overlay" role="dialog" aria-modal="true" aria-labelledby="dmsWnHeading">
            <div class="dms-wn-dialog">
                <div class="dms-wn-header">
                    <div style="display: flex; align-items: center; gap: 10px; min-width: 0;">
                        <div class="dms-wn-header-icon">
                            <i data-lucide="sparkles" style="width: 20px; height: 20px;"></i>
                        </div>
                        <div style="min-width: 0;">
                            <h3 id="dmsWnHeading" style="margin: 0; font-size: 1.12rem; font-weight: 800; color: #fff;">
                                {{ __('Sistemde Neler Yeni?') }}
                            </h3>
                            <div id="dmsWnSubtitle" style="font-size: 0.78rem; color: rgba(255,255,255,0.88); margin-top: 2px;">
                                {{ __('KÖKSAN DMS güncel özellikler ve iyileştirmeler') }}
                            </div>
                        </div>
                    </div>
                    <button type="button" id="dmsWnCloseX" class="dms-wn-close-x" aria-label="{{ __('Kapat') }}">&times;</button>
                </div>

                <div id="dmsWnTabs" class="dms-wn-tabs" style="display: none;"></div>

                <div id="dmsWnBody" class="dms-wn-body"></div>

                <div class="dms-wn-footer">
                    <label class="dms-wn-mute-label">
                        <input type="checkbox" id="dmsWnMuteCheckbox">
                        <span>{{ __('Yeni güncellemelerde otomatik açılmasın') }}</span>
                    </label>
                    <div class="dms-wn-footer-actions">
                        <button type="button" id="dmsWnSnoozeBtn" class="btn btn-sm btn-outline-secondary">{{ __('Şimdi Değil') }}</button>
                        <button type="button" id="dmsWnAckBtn" class="btn btn-sm btn-primary" style="font-weight: 700;">{{ __('Anladım, Kapat') }}</button>
                    </div>
                </div>
            </div>
        </div>

        @php
            $dmsFlashToasts = array_values(array_filter([
                session('success') ? ['type' => 'success', 'message' => session('success')] : null,
                session('error') ? ['type' => 'error', 'message' => session('error')] : null,
                session('warning') ? ['type' => 'warning', 'message' => session('warning')] : null,
                session('info') ? ['type' => 'info', 'message' => session('info')] : null,
            ]));
            $dmsReleasePayload = app(\App\Services\ReleaseNoteService::class)->getPayloadForUser(auth()->user());
            $dmsCurrentUserId = (int) auth()->id();
            $dmsCanGlobalDrop = auth()->user()->can('menu.documents') && !request()->routeIs('documents.create', 'documents.batch.*');
            $dmsCreateDocUrl = route('documents.create');
        @endphp

        @if ($dmsCanGlobalDrop)
            {{-- GOOGLE DRIVE TARZI GLOBAL SÜRÜKLE-BIRAK YÜKLEME KATMANI --}}
            <div id="dmsGlobalDropOverlay" class="dms-global-drop-overlay" aria-hidden="true">
                <div class="dms-global-drop-frame">
                    <div class="dms-global-drop-icon">
                        <i data-lucide="upload-cloud" style="width: 44px; height: 44px;"></i>
                    </div>
                    <h2 id="dmsGlobalDropTitle" class="dms-global-drop-title">
                        {{ __('Yeni Belge Yüklemek İçin Dosyaları Bırakın') }}
                    </h2>
                    <div id="dmsGlobalDropBadge" class="dms-global-drop-badge" style="display: none;"></div>
                    <p id="dmsGlobalDropSub" class="dms-global-drop-sub">
                        {{ __('Tek veya çoklu dosya bırakabilirsiniz; dosyalar toplu yükleme ekranında anında hazır olacaktır.') }}
                    </p>
                    <div class="dms-global-drop-hint">
                        {{ __('PDF, Word, Excel, UYAP (.udf), Görsel, Video (MP4/WebM/MOV), ZIP/RAR · Belge :docMax MB / Video :vidMax MB · İptal için ESC', ['docMax' => config('dms.uploads.max_single_file_size', 20), 'vidMax' => config('dms.uploads.max_video_file_size', 200)]) }}
                    </div>
                </div>
            </div>
        @endif

        <script>
            window.DMS_USER_ID = @json($dmsCurrentUserId);
            window.DMS_RELEASE_NOTES = @json($dmsReleasePayload);
            window.DMS_CAN_GLOBAL_DROP = @json($dmsCanGlobalDrop);
            window.DMS_CREATE_DOC_URL = @json($dmsCreateDocUrl);
            window.DMS_PIN_FOLDER_BASE_URL = @json(url('/workspace/folders'));
            window.DMS_CLEAR_RECENT_URL = @json(route('workspace.recent.clear'));
            window.DMS_QUICK_SEARCH_URL = @json(route('api.quick-search'));
            window.DMS_DOCUMENTS_BASE_URL = @json(url('/documents'));
            window.DMS_FLASH_TOASTS = @json($dmsFlashToasts);
        </script>
        <script src="{{ asset('js/dms-ui-enhancements.js') }}?v={{ file_exists(public_path('js/dms-ui-enhancements.js')) ? filemtime(public_path('js/dms-ui-enhancements.js')) : '1' }}"></script>
    @endauth

    @stack('scripts')
</body>
</html>