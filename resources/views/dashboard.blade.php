<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=0">
<link rel="shortcut icon" type="image/x-icon" href="assets/img/favicon.ico">
<title>OpsCore | Wallet Dashboard</title>
<link rel="stylesheet" type="text/css" href="assets/css/bootstrap.min.css">
<link rel="stylesheet" type="text/css" href="assets/plugins/fontawesome/css/fontawesome.min.css">
<link rel="stylesheet" type="text/css" href="assets/plugins/fontawesome/css/all.min.css">
<link rel="stylesheet" href="assets/plugins/datatables/datatables.min.css">
<link rel="stylesheet" type="text/css" href="assets/css/select2.min.css">

<link rel="stylesheet" href="assets/plugins/feather/feather.css">

<link rel="stylesheet" href="assets/css/bootstrap-datetimepicker.min.css">

<link rel="stylesheet" href="assets/plugins/daterangepicker/daterangepicker.css">
<link rel="stylesheet" type="text/css" href="assets/css/style.css">
<style>
    .header, #sidebar, .sidebar-overlay { display: none !important; }
    .opscore-sidebar {
        background: #101827;
        bottom: 0;
        color: #fff;
        display: flex;
        flex-direction: column;
        left: 0;
        padding: 0 18px 18px;
        position: fixed;
        top: 0;
        width: 240px;
        z-index: 1045;
        transition: transform .25s ease;
    }
    .opscore-sidebar__brand {
        align-items: center;
        border-bottom: 1px solid #253247;
        color: #fff;
        display: flex;
        gap: 12px;
        margin: 0 -18px;
        min-height: 128px;
        padding: 22px;
        text-decoration: none;
    }
    .opscore-sidebar__brand-icon {
        align-items: center;
        background: linear-gradient(145deg, #9b5cff, #5d51e8);
        border-radius: 18px;
        box-shadow: 0 12px 24px rgba(102, 79, 232, .22);
        display: flex;
        font-size: 22px;
        height: 56px;
        justify-content: center;
        width: 56px;
    }
    .opscore-sidebar__brand-title { display: block; font-size: 24px; font-weight: 700; line-height: 1.1; }
    .opscore-sidebar__brand-subtitle { color: #94a3b8; display: block; font-size: 7px; letter-spacing: .13em; margin-top: 7px; white-space: nowrap; }
    .opscore-sidebar__section { color: #8492ab; font-size: 10px; font-weight: 700; letter-spacing: .18em; margin: 20px 10px 8px; text-transform: uppercase; }
    .opscore-sidebar__nav { display: grid; gap: 4px; }
    .opscore-sidebar__nav a {
        align-items: center;
        border-left: 4px solid transparent;
        border-radius: 12px;
        box-sizing: border-box;
        color: #b6c2d7;
        display: flex;
        font-size: 14px;
        font-weight: 600;
        gap: 13px;
        min-height: 44px;
        padding: 8px 13px;
        text-decoration: none;
        width: 100%;
    }
    .opscore-sidebar__nav a i { color: currentColor; font-size: 19px; width: 22px; }
    .opscore-sidebar__nav a.active, .opscore-sidebar__nav a:hover { background: #27334c; border-left-color: #8b5cf6; color: #fff; }
    .opscore-sidebar__logout { margin-top: auto; }
    .opscore-sidebar__logout button { background: transparent; border: 0; color: #fca5a5; padding: 10px 12px; text-align: left; width: 100%; }
    .opscore-topbar {
        align-items: center;
        background: #fff;
        display: flex;
        height: 104px;
        gap: 28px;
        justify-content: flex-start;
        left: 240px;
        padding: 0 28px;
        position: fixed;
        right: 0;
        top: 0;
        z-index: 1040;
        transition: left .25s ease;
    }
    .opscore-topbar__back { background: #2f55d4; border: 0; border-radius: 50%; color: #fff; cursor: pointer; height: 36px; line-height: 36px; text-align: center; width: 36px; }
    .opscore-topbar__title { color: #111827; font-size: 29px; font-weight: 700; line-height: 1.1; margin: 0; }
    .opscore-topbar__subtitle { color: #7b8190; font-size: 18px; margin: 6px 0 0; }
    .page-wrapper { margin-left: 240px !important; padding-top: 104px; transition: margin-left .25s ease; width: calc(100% - 240px) !important; }
    body.opscore-sidebar-collapsed .opscore-sidebar { transform: translateX(-240px); }
    body.opscore-sidebar-collapsed .opscore-topbar { left: 0; }
    body.opscore-sidebar-collapsed .page-wrapper { margin-left: 0 !important; width: 100% !important; }
    body.opscore-sidebar-collapsed .opscore-topbar__back i { transform: rotate(180deg); }
    .opscore-topbar__back i { transition: transform .25s ease; }
    @media (max-width: 767px) {
        .opscore-sidebar { position: static; width: 100%; }
        .opscore-topbar { left: 0; position: static; }
        .page-wrapper { margin-left: 0 !important; width: 100% !important; }
    }
</style>
</head>
<body>
<div class="main-wrapper">

<div class="header">
<div class="header-left">
<a href="{{ route('dashboard') }}" class="logo">
<span>OpsCore</span>
</a>
</div>
<div class="left-right-menu">
<a id="toggle_btn" class="left-chev" href="javascript:void(0);"><i class="fas fa-chevron-left"></i></a>
</div>
<a id="mobile_btn" class="mobile_btn float-left" href="#sidebar"><i class="fas fa-bars"></i></a>
<div class="header-nav-blk">
<h4>Dashboard</h4>
</div>
<ul class="nav user-menu user-menu-group float-end">
<li class="live-grp">
<h5>Live <span class="live-dark"></span></h5>
</li>
<li class="top-liv-search">
<form>
<input type="text" class="form-control" placeholder="Search here">
<button class="btn" type="submit"><img src="assets/img/icon/search-icon.svg" alt=""></button>
</form>
</li>
<li class="exchange-btn">
<a href="javascript:;" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#currency"><img src="assets/img/icon/exchange-icon.svg" alt="" class="me-1">Currency Exchange</a>
</li>
<li class="currency-list">
<div class="form-group mb-0">
<select class="form-control select">
<option selected>USD</option>
<option>USE</option>
<option>USD</option>
</select>
</div>
</li>
<li class="nav-item dropdown d-none d-sm-block ">
<a href="javascript:void(0);" id="open_msg_box" class="hasnotifications nav-link bg-box"><img src="assets/img/icon/message-icon.svg" alt=""></a>
</li>
<li class="nav-item dropdown d-none d-sm-block ">
<a href="#" class="dropdown-toggle nav-link bg-box " data-bs-toggle="dropdown"><img src="assets/img/icon/note-icon.svg" alt=""> </a>
<div class="dropdown-menu notifications">
<div class="topnav-dropdown-header">
<span>Notifications</span>
</div>
<div class="drop-scroll">
<ul class="notification-list">
<li class="notification-message">
<a href="activities.html">
<div class="media d-flex ">
<span class="avatar flex-shrink-0">
<img alt="John Doe" src="assets/img/user.jpg" class="img-fluid rounded-circle">
</span>
<div class="media-body flex-grow-1">
<p class="noti-details"><span class="noti-title">John Doe</span> added new task <span class="noti-title"></span></p>
<p class="noti-time"><span class="notification-time">4 mins ago</span></p>
</div>
</div>
</a>
</li>
<li class="notification-message">
<a href="activities.html">
<div class="media d-flex ">
<span class="avatar flex-shrink-0">V</span>
<div class="media-body flex-grow-1">
<p class="noti-details"><span class="noti-title">Tarah Shropshire</span> changed the task name <span class="noti-title"></span></p>
<p class="noti-time"><span class="notification-time">6 mins ago</span></p>
</div>
</div>
</a>
</li>
<li class="notification-message">
<a href="activities.html">
<div class="media d-flex ">
<span class="avatar flex-shrink-0">L</span>
<div class="media-body flex-grow-1">
<p class="noti-details"><span class="noti-title">Misty Tison</span> added <span class="noti-title">Domenic Houston</span> and <span class="noti-title">Claire Mapes</span> to project <span class="noti-title"> module</span></p>
<p class="noti-time"><span class="notification-time">8 mins ago</span></p>
</div>
</div>
</a>
</li>
<li class="notification-message">
<a href="activities.html">
<div class="media d-flex ">
<span class="avatar flex-shrink-0">G</span>
<div class="media-body flex-grow-1">
<p class="noti-details"><span class="noti-title">Rolland Webber</span> completed task <span class="noti-title"></span></p>
<p class="noti-time"><span class="notification-time">12 mins ago</span></p>
</div>
</div>
</a>
</li>
<li class="notification-message">
<a href="activities.html">
<div class="media d-flex ">
<span class="avatar flex-shrink-0">V</span>
<div class="media-body flex-grow-1">
<p class="noti-details"><span class="noti-title">Bernardo Galaviz</span> added new task <span class="noti-title">Private chat module</span></p>
<p class="noti-time"><span class="notification-time">2 days ago</span></p>
</div>
</div>
</a>
</li>
</ul>
</div>
<div class="topnav-dropdown-footer">
<a href="activities.html">View all Notifications</a>
</div>
</div>
</li>
<li class="nav-item dropdown has-arrow user-profile-list">
<a href="#" class="dropdown-toggle nav-link user-link" data-bs-toggle="dropdown">
<span class="user-img"><img class="rounded-circle" src="assets/img/profile/user-03.jpg" width="40" alt="Admin">
<span class="status online"></span>
</span>
<div class="user-names">
<h5>{{ auth()->user()->name }}</h5>
<span>Administrator</span>
</div>
</a>
<div class="dropdown-menu">
<a class="dropdown-item" href="profile.html">My Profile</a>
<a class="dropdown-item" href="edit-profile.html">Edit Profile</a>
<a class="dropdown-item" href="settings.html">Settings</a>
<form action="{{ route('logout') }}" method="POST">
@csrf
<button type="submit" class="dropdown-item">Logout</button>
</form>
</div>
</li>
</ul>
<div class="dropdown mobile-user-menu float-end">
<a href="#" class="nav-link dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="fas fa-ellipsis-v"></i></a>
<div class="dropdown-menu dropdown-menu-right">
<a class="dropdown-item" href="profile.html">My Profile</a>
<a class="dropdown-item" href="edit-profile.html">Edit Profile</a>
<a class="dropdown-item" href="settings.html">Settings</a>
<form action="{{ route('logout') }}" method="POST">
@csrf
<button type="submit" class="dropdown-item">Logout</button>
</form>
</div>
</div>
</div>


<div class="sidebar" id="sidebar">
<div class="sidebar-inner slimscroll">
<div id="sidebar-menu" class="sidebar-menu">
<ul>
<li>
<a class="active" href="{{ route('dashboard') }}"><img src="assets/img/icon/menu-icon-01.svg" alt="img"> <span>Dashboard</span></a>
</li>
<li>
<a href="buy-crypto.html"><img src="assets/img/icon/menu-icon-02.svg" alt="img"> <span>Buy & Sell</span></a>
</li>
<li>
<a href="trading.html"><img src="assets/img/icon/menu-icon-03.svg" alt="img"> <span>Trading</span></a>
</li>
<li>
<a href="market.html"><img src="assets/img/icon/menu-icon-04.svg" alt="img"> <span>Marketcap</span></a>
</li>
<li class="submenu">
<a href="#"><img src="assets/img/icon/menu-icon-13.svg" alt="img"> <span> Transactions </span> <span class="menu-arrow"></span></a>
<ul style="display: none;">
<li><a href="transactions.html"><i class="feather-more-horizontal"></i><span> View Transactions</span></a></li>
<li><a href="transactions-search.html"><i class="feather-more-horizontal"></i><span> Transaction Search</span></a></li>
<li><a href="transactions-single.html"><i class="feather-more-horizontal"></i> <span>Single Transaction</span></a></li>
</ul>
</li>
<li class="active">
<a href="{{ route('dashboard') }}"><img src="assets/img/icon/menu-icon-05.svg" alt="img"> <span>Wallet</span></a>
</li>
<li class="submenu">
<a href="#"><img src="assets/img/icon/menu-icon-06.svg" alt="img"> <span> Apps </span> <span class="menu-arrow"></span></a>
<ul style="display: none;">
<li><a href="chat.html"><i class="feather-more-horizontal"></i><span> Chats</span></a></li>
<li class="submenu">
<a href="#"><i class="feather-more-horizontal"></i> <span> Calls</span> <span class="menu-arrow"></span></a>
<ul style="display: none;">
<li><a href="voice-call.html">Voice Call</a></li>
<li><a href="video-call.html">Video Call</a></li>
<li><a href="javascript:;" data-bs-toggle="modal" data-bs-target="#incoming">Incoming Call</a></li>
</ul>
</li>
<li><a href="calendar.html"><i class="feather-more-horizontal"></i><span> Calendar</span></a></li>
<li><a href="inbox.html"><i class="feather-more-horizontal"></i><span> Email</span></a></li>
</ul>
</li>
<li class="submenu">
<a href="#"><img src="assets/img/icon/menu-icon-07.svg" alt="img"> <span> Employees </span> <span class="menu-arrow"></span></a>
<ul style="display: none;">
<li><a href="employees.html">Employees List</a></li>
<li><a href="leaves.html">Leaves</a></li>
<li><a href="holidays.html">Holidays</a></li>
<li><a href="attendance.html">Attendance</a></li>
</ul>
</li>
<li class="submenu">
<a href="#"><img src="assets/img/icon/menu-icon-08.svg" alt="img"> <span> Accounts </span> <span class="menu-arrow"></span></a>
<ul style="display: none;">
<li><a href="invoices.html">Invoices</a></li>
<li><a href="payments.html">Payments</a></li>
<li><a href="expenses.html">Expenses</a></li>
<li><a href="taxes.html">Taxes</a></li>
<li><a href="provident-fund.html">Provident Fund</a></li>
</ul>
</li>
<li class="submenu">
<a href="#"><img src="assets/img/icon/menu-icon-09.svg" alt="img"> <span> Payroll </span> <span class="menu-arrow"></span></a>
<ul style="display: none;">
<li><a href="salary.html"> Employee Salary </a></li>
<li><a href="salary-view.html"> Payslip </a></li>
</ul>
</li>
<li>
<a href="activities.html"><img src="assets/img/icon/menu-icon-10.svg" alt="img"> <span>Activities</span></a>
</li>
<li class="submenu">
<a href="#"><img src="assets/img/icon/menu-icon-11.svg" alt="img"> <span> Reports </span> <span class="menu-arrow"></span></a>
<ul style="display: none;">
<li><a href="expense-reports.html"> Expense Report </a></li>
<li><a href="invoice-reports.html"> Invoice Report </a></li>
</ul>
</li>
<li>
<a href="settings.html"><img src="assets/img/icon/menu-icon-12.svg" alt="img"> <span>Settings</span></a>
</li>
<li class="menu-title">UI Elements</li>
<li class="submenu">
<a href="#"><i class="fas fa-laptop"></i> <span> Components</span> <span class="menu-arrow"></span></a>
<ul style="display: none;">
<li><a href="uikit.html">UI Kit</a></li>
<li><a href="typography.html">Typography</a></li>
<li><a href="tabs.html">Tabs</a></li>
</ul>
</li>
<li class="submenu">
<a href="#"><i class="fas fa-cube"></i> <span> Elements</span> <span class="menu-arrow"></span></a>
<ul style="display: none;">
<li><a href="sweetalerts.html">Sweet Alerts</a></li>
<li><a href="tooltip.html">Tooltip</a></li>
<li><a href="popover.html">Popover</a></li>
<li><a href="ribbon.html">Ribbon</a></li>
<li><a href="clipboard.html">Clipboard</a></li>
<li><a href="drag-drop.html">Drag & Drop</a></li>
<li><a href="rangeslider.html">Range Slider</a></li>
<li><a href="rating.html">Rating</a></li>
<li><a href="toastr.html">Toastr</a></li>
<li><a href="text-editor.html">Text Editor</a></li>
<li><a href="counter.html">Counter</a></li>
<li><a href="scrollbar.html">Scrollbar</a></li>
<li><a href="spinner.html">Spinner</a></li>
<li><a href="notification.html">Notification</a></li>
<li><a href="lightbox.html">Lightbox</a></li>
<li><a href="stickynote.html">Sticky Note</a></li>
<li><a href="timeline.html">Timeline</a></li>
<li><a href="horizontal-timeline.html">Horizontal Timeline</a></li>
<li><a href="form-wizard.html">Form Wizard</a></li>
</ul>
</li>
<li class="submenu">
 <a href="#"><i class="fas fa-award"></i> <span> Icons</span> <span class="menu-arrow"></span></a>
<ul style="display: none;">
<li><a href="icon-fontawesome.html">Fontawesome Icons</a></li>
<li><a href="icon-feather.html">Feather Icons</a></li>
<li><a href="icon-ionic.html">Ionic Icons</a></li>
<li><a href="icon-material.html">Material Icons</a></li>
<li><a href="icon-pe7.html">Pe7 Icons</a></li>
<li><a href="icon-simpleline.html">Simpleline Icons</a></li>
<li><a href="icon-themify.html">Themify Icons</a></li>
<li><a href="icon-weather.html">Weather Icons</a></li>
<li><a href="icon-typicon.html">Typicon Icons</a></li>
<li><a href="icon-flag.html">Flag Icons</a></li>
</ul>
</li>
<li class="submenu">
<a href="#"><i class="fas fa-edit"></i> <span> Forms</span> <span class="menu-arrow"></span></a>
<ul style="display: none;">
<li><a href="form-basic-inputs.html">Basic Inputs</a></li>
<li><a href="form-input-groups.html">Input Groups</a></li>
<li><a href="form-horizontal.html">Horizontal Form</a></li>
<li><a href="form-vertical.html">Vertical Form</a></li>
<li><a href="form-mask.html">Form Mask </a></li>
<li><a href="form-validation.html">Form Validation </a></li>
<li><a href="form-select2.html">Form Select2 </a></li>
<li><a href="form-fileupload.html">File Upload </a></li>
</ul>
</li>
<li class="submenu">
<a href="#"><i class="fas fa-table"></i> <span> Tables</span> <span class="menu-arrow"></span></a>
<ul style="display: none;">
<li><a href="tables-basic.html">Basic Tables</a></li>
<li><a href="tables-datatables.html">Data Table</a></li>
</ul>
</li>
<li class="submenu">
<a href="#"><i class="fas fa-chart-area" aria-hidden="true"></i><span> Charts</span> <span class="menu-arrow"></span></a>
<ul style="display: none;">
<li><a href="morris.html">Morris chart</a></li>
<li><a href="chartjs.html">Am4charts</a></li>
<li><a href="chart-apex.html">Apex Charts</a></li>
<li><a href="chart-js.html">Chart Js</a></li>
<li><a href="chart-flot.html">Flot Charts</a></li>
<li><a href="chart-peity.html">Peity Charts</a></li>
<li><a href="chart-c3.html">C3 Charts</a></li>
</ul>
</li>
<li class="menu-title">Extras</li>
<li class="submenu">
<a href="#"><i class="fas fa-columns"></i> <span>Pages</span> <span class="menu-arrow"></span></a>
<ul style="display: none;">
<li><a href="login.html"> Login </a></li>
<li><a href="register.html"> Register </a></li>
<li><a href="forgot-password.html"> Forgot Password </a></li>
<li><a href="change-password2.html"> Change Password </a></li>
<li><a href="lock-screen.html"> Lock Screen </a></li>
<li><a href="profile.html"> Profile </a></li>
<li><a href="error-404.html">404 Error </a></li>
<li><a href="error-500.html">500 Error </a></li>
<li><a href="blank-page.html"> Blank Page </a></li>
</ul>
</li>
<li class="submenu">
<a href="javascript:void(0);"><i class="fas fa-share-alt"></i> <span>Multi Level</span> <span class="menu-arrow"></span></a>
<ul style="display: none;">
<li class="submenu">
<a href="javascript:void(0);"><span>Level 1</span> <span class="menu-arrow"></span></a>
<ul style="display: none;">
<li><a href="javascript:void(0);"><span>Level 2</span></a></li>
<li class="submenu">
<a href="javascript:void(0);"> <span> Level 2</span> <span class="menu-arrow"></span></a>
<ul style="display: none;">
<li><a href="javascript:void(0);">Level 3</a></li>
<li><a href="javascript:void(0);">Level 3</a></li>
</ul>
</li>
<li><a href="javascript:void(0);"><span>Level 2</span></a></li>
</ul>
</li>
<li>
<a href="javascript:void(0);"><span>Level 1</span></a>
</li>
</ul>
</li>
</ul>
<div class="track-portfolio">
<img src="assets/img/icon/track-icon.png" alt="">
<h4>Track your Portfolio in Real-time</h4>
<p>Lorem ipsum dolor sit amet, consectetur adipiscing elit.</p>
<a href="javascript:;" class="btn btn-primary">Know More</a>
</div>
<div class="need-btn">
<a href="javascript:;" class="btn btn-primary">Need help?</a>
</div>
<div class="logout-btn">
<form action="{{ route('logout') }}" method="POST">
@csrf
<button type="submit" class="btn btn-primary"><img src="assets/img/icon/lock-out.svg" class="me-2" alt="">Logout</button>
</form>
</div>
</div>
</div>
</div>


<aside class="opscore-sidebar">
<a class="opscore-sidebar__brand" href="{{ route('dashboard') }}">
<span class="opscore-sidebar__brand-icon"><i class="fas fa-cubes"></i></span>
<span>
<span class="opscore-sidebar__brand-title">OpsCore</span>
<span class="opscore-sidebar__brand-subtitle">OPERATIONS WORKSPACE</span>
</span>
</a>
<nav class="opscore-sidebar__nav">
<a class="active" href="{{ route('dashboard') }}"><i class="fas fa-th-large"></i>Dashboard</a>
<a href="{{ route('core-tasks') }}"><i class="fas fa-check-square"></i>Task Core</a>
</nav>
<div class="opscore-sidebar__section">Monitoring</div>
<nav class="opscore-sidebar__nav">
<a href="{{ route('server-monitor') }}"><i class="fas fa-server"></i>Server Monitor</a>
<a href="{{ route('database-monitor') }}"><i class="fas fa-database"></i>Database Monitor</a>
<a href="{{ route('ssl-monitor') }}"><i class="fas fa-shield-alt"></i>SSL Monitor</a>
<a href="{{ route('site-monitor') }}"><i class="fas fa-globe"></i>Site Monitor</a>
</nav>
<div class="opscore-sidebar__section">Operation</div>
<nav class="opscore-sidebar__nav">
<a href="{{ route('deployment-manager') }}"><i class="fas fa-rocket"></i>Deployment</a>
<a href="{{ route('file-manager') }}"><i class="fas fa-folder-open"></i>File Manager</a>
</nav>
<form class="opscore-sidebar__logout" action="{{ route('logout') }}" method="POST">
@csrf
<button type="submit">Logout</button>
</form>
</aside>

<header class="opscore-topbar">
<button id="sidebar-toggle" class="opscore-topbar__back" type="button" aria-label="Collapse sidebar" aria-expanded="true"><i class="fas fa-chevron-left"></i></button>
<div>
<h1 class="opscore-topbar__title">Dashboard</h1>
</div>
</header>

<div class="page-wrapper bg-wrapper">
<div class="content">
<div class="row">
<div class="col-sm-12">
<div class="wallet-header">
<div class="row">
<div class="col-xl-6 col-lg-5 col-md-5 d-flex align-items-center">
<div class="wel-come-name">
<h4>My Wallet</h4>
</div>
</div>
<div class="col-xl-6 col-lg-7 col-md-7">
<div class="welcome-wallet">
<div class="bookingrange btn-book ms-2 me-2">
<img src="assets/img/icon/calendar-icon.svg" alt="">
<span>10-26-2022 - 11-1-2022</span>
</div>
<div class="wallet-list">
<a href="javascript:;"><span><img src="assets/img/icon/add-wallet.svg" class="me-2" alt="">Add New Wallet</span></a>
</div>
</div>
</div>
</div>
</div>
<div class="wallet-group">
<div class="row">
<div class="col-xl-4 col-md-6 d-flex">
<div class="card-holder holder-blue">
<div class="main-balance-blk">
<div class="main-balance">
<h4>Main balance</h4>
<h3>$4626595</h3>
</div>
<div class="balance-bit-img">
<img src="assets/img/icon/watch-icon-08.svg" alt="">
</div>
</div>
<div class="card-valid-blk">
<div class="valid-holder me-4">
<p>Valid thru</p>
<h5>08/21</h5>
</div>
<div class="valid-holder">
<p>Card Holderr</p>
<h5>Daniel radcliff</h5>
</div>
</div>
</div>
</div>
<div class="col-xl-4 col-md-6 d-flex">
<div class="card-holder holder-light">
<div class="main-balance-blk">
<div class="main-balance">
<h4>Main balance</h4>
<h3>$4626595</h3>
</div>
<div class="balance-bit">
<img src="assets/img/card-icon.png" alt="">
</div>
</div>
<div class="card-valid-blk">
<div class="valid-holder me-4">
<p>Valid thru</p>
<h5>08/21</h5>
</div>
<div class="valid-holder">
<p>Card Holderr</p>
<h5>Daniel radcliff</h5>
</div>
</div>
</div>
</div>
<div class="col-xl-2 col-md-6 d-flex">
<div class="card wallet-widget">
<div class="circle-bar circle-bar2">
<div class="circle-graph2" data-percent="66">
<b>66%</b>
</div>
</div>
<div class="main-limit">
<p>Main Limits</p>
<h4>$10,000</h4>
</div>
</div>
</div>
<div class="col-xl-2 col-md-6 d-flex">
<div class="card wallet-widget">
<div class="circle-bar circle-bar3">
<div class="circle-graph3" data-percent="66">
<b>66%</b>
</div>
</div>
<div class="main-limit main-second">
<p>Seconds</p>
<h4>$500</h4>
</div>
</div>
</div>
</div>
</div>
<div class="quick-transfer-blk">
<div class="row">
<div class="col-xl-8 col-md-6 d-flex">
<div class="card transfer-blk">
<div class="transfer-quick">
<div class="quick-cont comman-head">
<h3>Quick Transfer</h3>
<p>Lorem ipsum dolor sit amet, consectetur adipiscing elit.</p>
</div>
<div class="form-group bit-coins mb-0">
<img src="assets/img/icon/watch-icon-08.svg" alt="">
<select class="form-control select">
<option selected>25,466654 BTC</option>
<option>15,466654 BTC</option>
<option>5,466654 BTC</option>
<option>2,466654 BTC</option>
</select>
</div>
</div>
<div class="row">
<div class="col-xl-6">
<div class="ex-forms mb-5">
<div class="row">
<div class="col-md-5">
<div class="form-group bg-hover exchange-bg mb-0">
<select class="form-control select">
<option selected>BTC</option>
<option>Ethereum</option>
<option>Ripple</option>
<option>Bitcoin</option>
<option>Cardano</option>
<option>Litecoin</option>
<option>NEO</option>
<option>Stellar</option>
<option>EOS</option>
<option>NEM</option>
</select>
</div>
</div>
<div class="col-md-7">
<div class="form-group mb-0 side-input">
<input type="text" class="form-control ">
</div>
</div>
</div>
</div>
</div>
<div class="col-xl-6">
<div class="form-group bg-hover mb-5">
<select class="form-control select">
<option selected>Aroon james</option>
<option>William Stephin</option>
<option>Bernardo James</option>
</select>
</div>
</div>
<div class="col-xl-8">
<div class="trans-text">
<p>Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut</p>
</div>
</div>
<div class="col-xl-4">
<div class="transfer-now-btn">
<a href="javascript:;" class="btn btn-primary">Transfer Now</a>
</div>
</div>
</div>
</div>
</div>
<div class="col-xl-4 col-md-6 d-flex">
<div class="card account-grp">
<div class="security-head">
<h3>Account Security</h3>
</div>
<div class="security-group">
<div class="verification-blk lock-clr">
<div class="security-box">
<img src="assets/img/icon/security-icon-01.svg" alt="">
</div>
<div class="security-name-blk">
<h4>2FA Authentication</h4>
<span class="secure-disable">Disabled</span>
</div>
<div class="material-switch security-switch">
<input id="staff_module" type="checkbox" checked>
<label for="staff_module" class="badge-active"></label>
</div>
</div>
</div>
<div class="security-group">
<div class="verification-blk phone-clr">
<div class="security-box">
<img src="assets/img/icon/security-icon-02.svg" alt="">
</div>
<div class="security-name-blk">
<h4>Phone Verification</h4>
<span class="secure-active">Active</span>
</div>
<div class="material-switch security-switch">
<input id="staff_module" type="checkbox">
<label for="staff_module" class="badge-active"></label>
</div>
</div>
</div>
<div class="security-group">
<div class="verification-blk mail-clr">
<div class="security-box">
<img src="assets/img/icon/security-icon-03.svg" alt="">
</div>
<div class="security-name-blk">
<h4>Recovery Email</h4>
<span class="secure-complete">Not completed</span>
</div>
<div class="material-switch security-switch">
<input id="staff_module" type="checkbox" checked>
<label for="staff_module" class="badge-active"></label>
</div>
</div>
</div>
</div>
</div>
</div>
</div>
@if (false)
<div class="buy-form">
<div class="border-watch">
<div class="row">
<div class="col d-flex align-items-center">
<div class="watch-head">
<h4>Transactions</h4>
</div>
</div>
<div class="col-auto d-flex">
<div class="trad-book-grp">
<div class="bookingrange btn-book me-2">
<img src="assets/img/icon/calendar-icon.svg" alt="">
<span></span>
</div>
<div class="down-range">
<a href="javascript:;"><img src="assets/img/icon/down-icon.svg" alt=""></a>
</div>
</div>
</div>
</div>
</div>
<div id="transaction-wallet"></div>
</div>
<div class="recent-buy comman-head">
<h3>Wallet</h3>
<p>Lorem ipsum dolor sit amet, consectetur adipiscing elit.</p>
<div class="row">
<div class="col-md-12">
<div class="buy-form-crypto mb-0">
<div class="border-watch mb-2">
<div class="row">
<div class="col-xl-9  d-flex align-items-center">
<div class="status-blk">
<div class="row">
<div class="col-lg-2">
<div class="action-head">
<h4>Latest actions </h4>
<span>(Showing 01 to 06 of 100)</span>
</div>
</div>
<div class="col-lg-3 d-flex align-items-center">
<div class="form-group date-border cal-icon">
<input type="text" class="form-control datetimepicker" placeholder="DD-MM-YYYY">
</div>
</div>
<div class="col-lg-3 d-flex align-items-center">
<div class="form-group date-border cal-icon">
<input type="text" class="form-control datetimepicker" placeholder="DD-MM-YYYY">
</div>
</div>
<div class="col-lg-2 d-flex align-items-center">
<div class="form-group bg-hover date-border">
<select class="form-control select">
<option>$ Amount</option>
<option>$ 11,723.40</option>
<option>$ 11,723.40 </option>
</select>
</div>
</div>
<div class="col-lg-2 d-flex align-items-center">
<div class="form-group bg-hover date-border">
<select class="form-control select">
<option>Status</option>
<option>Pending</option>
<option>Succes</option>
</select>
</div>
</div>
</div>
</div>
</div>
<div class="col-xl-3 d-flex align-items-center">
<label class="me-2">SortBy:</label>
<div class="form-group date-border sort-by cal-icon me-2">
<input type="text" class="form-control datetimepicker" placeholder="DD-MM-YYYY">
</div>
<div class="down-range date-border">
<a href="javascript:;"><img src="assets/img/icon/down-icon.svg" alt=""></a>
</div>
</div>
</div>
</div>
<div class="table-responsive">
<table class="datatable table  custom-table">
<thead>
<tr>
<th>ID No</th>
<th>Currency type</th>
<th style="min-width:110px;">Total </th>
<th style="min-width:110px;">Price</th>
<th style="min-width:110px;">Total Price</th>
<th style="min-width:110px;">Transaction</th>
<th style="min-width:90px;">Action</th>
</tr>
</thead>
<tbody>
<tr>
<td> <a href="javascript:;">#4562665</a></td>
<td class="currency-type"><img src="assets/img/icon/watch-icon-07.svg" alt="Award" class="me-2">Ethereum</td>
<td>0.568</td>
<td>$119.21</td>
<td>$ 1,50,000</td>
<td>
<span class="custom-badge status-green"><i class="fas fa-arrow-up" aria-hidden="true"></i> 263.54 %</span>
</td>
<td class="text-end">
<div class="dropdown dropdown-action">
<a href="#" class="action-icon dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="feather-more-vertical"></i></a>
<div class="dropdown-menu dropdown-menu-right" style="">
<a class="dropdown-item" href="javascript:;"><i class="fas fa-pencil-alt m-r-5"></i> Edit</a>
<a class="dropdown-item" href="javascript:;" data-bs-toggle="modal"><i class="fas fa-trash-alt m-r-5"></i> Delete</a>
</div>
</div>
</td>
</tr>
<tr>
<td> <a href="javascript:;">#4562665</a></td>
<td class="currency-type"><img src="assets/img/icon/watch-icon-01.svg" alt="Award" class="me-2">Ripple </td>
<td>1.568</td>
<td>$119.21</td>
<td>$ 1,50,000</td>
<td>
<span class="custom-badge status-green"><i class="fas fa-arrow-up" aria-hidden="true"></i> 263.54 %</span>
</td>
<td class="text-end">
<div class="dropdown dropdown-action">
<a href="#" class="action-icon dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="feather-more-vertical"></i></a>
<div class="dropdown-menu dropdown-menu-right" style="">
<a class="dropdown-item" href="javascript:;"><i class="fas fa-pencil-alt m-r-5"></i> Edit</a>
<a class="dropdown-item" href="javascript:;" data-bs-toggle="modal"><i class="fas fa-trash-alt m-r-5"></i> Delete</a>
</div>
</div>
</td>
</tr>
<tr>
<td> <a href="javascript:;">#4562665</a></td>
<td class="currency-type"><img src="assets/img/icon/watch-icon-02.svg" alt="Award" class="me-2">Cardeno </td>
<td>0.268</td>
<td>$119.21</td>
<td>$ 1,50,000</td>
<td>
<span class="custom-badge status-green"><i class="fas fa-arrow-up" aria-hidden="true"></i> 263.54 %</span>
</td>
<td class="text-end">
<div class="dropdown dropdown-action">
<a href="#" class="action-icon dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="feather-more-vertical"></i></a>
<div class="dropdown-menu dropdown-menu-right" style="">
<a class="dropdown-item" href="javascript:;"><i class="fas fa-pencil-alt m-r-5"></i> Edit</a>
<a class="dropdown-item" href="javascript:;" data-bs-toggle="modal"><i class="fas fa-trash-alt m-r-5"></i> Delete</a>
</div>
</div>
</td>
</tr>
<tr>
<td> <a href="javascript:;">#4562665</a></td>
<td class="currency-type"><img src="assets/img/icon/watch-icon-03.svg" alt="Award" class="me-2">NEO </td>
<td>2.568</td>
<td>$119.21</td>
<td>$ 1,50,000</td>
<td>
<span class="custom-badge status-green"><i class="fas fa-arrow-up" aria-hidden="true"></i> 263.54 %</span>
</td>
<td class="text-end">
<div class="dropdown dropdown-action">
<a href="#" class="action-icon dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="feather-more-vertical"></i></a>
<div class="dropdown-menu dropdown-menu-right" style="">
<a class="dropdown-item" href="javascript:;"><i class="fas fa-pencil-alt m-r-5"></i> Edit</a>
<a class="dropdown-item" href="javascript:;" data-bs-toggle="modal"><i class="fas fa-trash-alt m-r-5"></i> Delete</a>
</div>
</div>
</td>
</tr>
<tr>
<td> <a href="javascript:;">#4562665</a></td>
<td class="currency-type"><img src="assets/img/icon/watch-icon-08.svg" alt="Award" class="me-2">BTC </td>
<td>0.568</td>
<td>$119.21</td>
<td>$ 1,50,000</td>
<td>
<span class="custom-badge status-green"><i class="fas fa-arrow-up" aria-hidden="true"></i> 263.54 %</span>
</td>
<td class="text-end">
<div class="dropdown dropdown-action">
<a href="#" class="action-icon dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="feather-more-vertical"></i></a>
<div class="dropdown-menu dropdown-menu-right" style="">
<a class="dropdown-item" href="javascript:;"><i class="fas fa-pencil-alt m-r-5"></i> Edit</a>
<a class="dropdown-item" href="javascript:;" data-bs-toggle="modal"><i class="fas fa-trash-alt m-r-5"></i> Delete</a>
</div>
</div>
 </td>
</tr>
</tbody>
</table>
</div>
</div>
</div>
</div>
</div>
</div>
</div>
</div>
</div>
@endif
<div class="notification-box">
<div class="msg-sidebar notifications msg-noti">
<div class="topnav-dropdown-header">
<span>Messages</span>
</div>
<div class="drop-scroll msg-list-scroll" id="msg_list">
<ul class="list-box">
<li>
<a href="chat.html">
<div class="list-item">
<div class="list-left">
<span class="avatar">R</span>
</div>
<div class="list-body">
<span class="message-author">Richard Miles </span>
<span class="message-time">12:28 AM</span>
<div class="clearfix"></div>
<span class="message-content">Lorem ipsum dolor sit amet, consectetur adipiscing</span>
</div>
</div>
</a>
</li>
<li>
<a href="chat.html">
<div class="list-item new-message">
<div class="list-left">
<span class="avatar">J</span>
</div>
<div class="list-body">
<span class="message-author">John Doe</span>
<span class="message-time">1 Aug</span>
<div class="clearfix"></div>
<span class="message-content">Lorem ipsum dolor sit amet, consectetur adipiscing</span>
</div>
</div>
</a>
</li>
<li>
<a href="chat.html">
<div class="list-item">
<div class="list-left">
<span class="avatar">T</span>
</div>
<div class="list-body">
<span class="message-author"> Tarah Shropshire </span>
<span class="message-time">12:28 AM</span>
<div class="clearfix"></div>
<span class="message-content">Lorem ipsum dolor sit amet, consectetur adipiscing</span>
</div>
</div>
</a>
</li>
<li>
<a href="chat.html">
<div class="list-item">
<div class="list-left">
<span class="avatar">M</span>
</div>
<div class="list-body">
<span class="message-author">Mike Litorus</span>
<span class="message-time">12:28 AM</span>
<div class="clearfix"></div>
<span class="message-content">Lorem ipsum dolor sit amet, consectetur adipiscing</span>
</div>
</div>
</a>
</li>
<li>
<a href="chat.html">
<div class="list-item">
<div class="list-left">
<span class="avatar">C</span>
</div>
<div class="list-body">
<span class="message-author"> Catherine Manseau </span>
<span class="message-time">12:28 AM</span>
<div class="clearfix"></div>
<span class="message-content">Lorem ipsum dolor sit amet, consectetur adipiscing</span>
</div>
</div>
</a>
</li>
<li>
<a href="chat.html">
<div class="list-item">
<div class="list-left">
<span class="avatar">D</span>
</div>
<div class="list-body">
<span class="message-author"> Domenic Houston </span>
<span class="message-time">12:28 AM</span>
<div class="clearfix"></div>
<span class="message-content">Lorem ipsum dolor sit amet, consectetur adipiscing</span>
</div>
</div>
</a>
</li>
<li>
<a href="chat.html">
<div class="list-item">
<div class="list-left">
<span class="avatar">B</span>
</div>
<div class="list-body">
<span class="message-author"> Buster Wigton </span>
<span class="message-time">12:28 AM</span>
<div class="clearfix"></div>
<span class="message-content">Lorem ipsum dolor sit amet, consectetur adipiscing</span>
</div>
</div>
</a>
</li>
<li>
<a href="chat.html">
<div class="list-item">
<div class="list-left">
<span class="avatar">R</span>
</div>
<div class="list-body">
<span class="message-author"> Rolland Webber </span>
<span class="message-time">12:28 AM</span>
<div class="clearfix"></div>
<span class="message-content">Lorem ipsum dolor sit amet, consectetur adipiscing</span>
 </div>
</div>
</a>
</li>
<li>
<a href="chat.html">
<div class="list-item">
<div class="list-left">
<span class="avatar">C</span>
</div>
<div class="list-body">
<span class="message-author"> Claire Mapes </span>
<span class="message-time">12:28 AM</span>
<div class="clearfix"></div>
<span class="message-content">Lorem ipsum dolor sit amet, consectetur adipiscing</span>
</div>
</div>
</a>
</li>
<li>
<a href="chat.html">
<div class="list-item">
<div class="list-left">
<span class="avatar">M</span>
</div>
<div class="list-body">
<span class="message-author">Melita Faucher</span>
<span class="message-time">12:28 AM</span>
<div class="clearfix"></div>
<span class="message-content">Lorem ipsum dolor sit amet, consectetur adipiscing</span>
</div>
</div>
</a>
</li>
<li>
<a href="chat.html">
<div class="list-item">
<div class="list-left">
<span class="avatar">J</span>
</div>
<div class="list-body">
<span class="message-author">Jeffery Lalor</span>
<span class="message-time">12:28 AM</span>
<div class="clearfix"></div>
<span class="message-content">Lorem ipsum dolor sit amet, consectetur adipiscing</span>
</div>
</div>
</a>
</li>
<li>
<a href="chat.html">
<div class="list-item">
<div class="list-left">
<span class="avatar">L</span>
</div>
<div class="list-body">
<span class="message-author">Loren Gatlin</span>
<span class="message-time">12:28 AM</span>
<div class="clearfix"></div>
<span class="message-content">Lorem ipsum dolor sit amet, consectetur adipiscing</span>
</div>
</div>
</a>
</li>
<li>
<a href="chat.html">
<div class="list-item">
<div class="list-left">
<span class="avatar">T</span>
</div>
<div class="list-body">
<span class="message-author">Tarah Shropshire</span>
<span class="message-time">12:28 AM</span>
<div class="clearfix"></div>
<span class="message-content">Lorem ipsum dolor sit amet, consectetur adipiscing</span>
</div>
</div>
</a>
</li>
</ul>
</div>
<div class="topnav-dropdown-footer">
<a href="chat.html">See all messages</a>
</div>
</div>
</div>
</div>

<div class="sidebar-overlay" data-reff=""></div>

<div class="modal fade exchange-currency-bg" id="currency">
<div class="modal-dialog modal-dialog-centered">
<div class="modal-content">

<div class="modal-header">
<a class="btn-closes" data-bs-dismiss="modal"><i class="feather-x"></i></a>
</div>

<div class="modal-body">
<div class="crypto-exchange">
<div class="card-title">
<h4 class="page-title">Exchange Cryptocurrency </h4>
</div>
<p class="ms-2 ps-2 pe-4">Transfer from one wallet to another within seconds. It's that simple.</p>
<div class="row">
<div class="col-lg-12">
<div class="exchange-form">
<form>
<div class="form-row ">
<div class="form-group col-md-12">
<input type="text" class="form-control" placeholder="1.432">
</div>
<div class="form-group bg-hover col-md-12">
<select class="form-control select">
<option selected>BTC</option>
<option>Ethereum</option>
<option>Ripple</option>
<option>Bitcoin</option>
<option>Cardano</option>
<option>Litecoin</option>
<option>NEO</option>
<option>Stellar</option>
<option>EOS</option>
<option>NEM</option>
</select>
</div>
<div class="col-md-12">
<button type="button" class="btn btn-primary represh-btn mb-4"><i class="fas fa-exchange-alt" aria-hidden="true"></i></button>
</div>
<div class="form-group col-md-12 ">
<input type="text" class="form-control " placeholder="338">
</div>
<div class="form-group bg-hover col-md-12">
<select class="form-control select">
<option selected>BTC</option>
<option>Ethereum</option>
<option>Ripple</option>
<option>Bitcoin</option>
<option>Cardano</option>
<option>Litecoin</option>
<option>NEO</option>
<option>Stellar</option>
<option>EOS</option>
<option>NEM</option>
</select>
</div>
<div class="text-center">
<button class="btn btn-primary submit-btn mt-2">Exchange Now</button>
</div>
</div>
</form>
</div>
</div>
</div>
</div>
</div>
</div>
</div>
</div>


<div class="modal fade exchange-currency-bg" id="incoming">
<div class="modal-dialog modal-dialog-centered">
<div class="modal-content">

<div class="modal-body">
<div class="crypto-income-blk text-center">
<div class="voice-call-user">
<img src="assets/img/profile/avatar-01.jpg" alt="img">
<h3>Bernardo James</h3>
<p>Senior Developer</p>
</div>
<div class="calling-income">
<h4>Calling...</h4>
</div>
<div class="voice-menu-income comman-flex">
<a href="javascript:;" class="btn btn-primary call-remove comman-flex me-2" data-bs-dismiss="modal"><img src="assets/img/icon/call-remove.svg" alt="img"></a>
<a href="javascript:;" class="btn btn-primary call-received comman-flex"><img src="assets/img/icon/call-received.svg" alt="img"></a>
</div>
</div>
</div>
</div>
</div>
</div>


<script src="assets/js/jquery-3.6.0.min.js"></script>

<script src="assets/js/popper.min.js"></script>
<script src="assets/js/bootstrap.bundle.min.js"></script>

<script src="{{ asset('assets/plugins/sweetalert/sweetalert2.all.min.js') }}"></script>

<script src="assets/js/feather.min.js"></script>

<script src="assets/plugins/datatables/jquery.dataTables.min.js"></script>
<script src="assets/plugins/datatables/datatables.min.js"></script>

<script src="assets/js/select2.min.js"></script>
<script src="assets/plugins/amchart/js/core.js"></script>
<script src="assets/plugins/amchart/js/charts.js"></script>
<script src="assets/plugins/amchart/js/animated.js"></script>
<script src="assets/plugins/amchart/js/am-charts.js"></script>

<script src="assets/plugins/moment/moment.min.js"></script>
<script src="assets/plugins/daterangepicker/daterangepicker.js"></script>
<script src="assets/js/bootstrap-datetimepicker.min.js"></script>

<script src="assets/plugins/apexchart/apexcharts.min.js"></script>
<script src="assets/plugins/apexchart/chart-data.js"></script>

<script src="assets/js/jquery.slimscroll.js"></script>

<script src="assets/js/circle-progress.min.js"></script>

<script src="assets/js/app.js"></script>
<script>
    const dashboardAlert = @json(session('swal'));
    if (dashboardAlert) {
        Swal.fire({ confirmButtonColor: '#2f55d4', ...dashboardAlert });
    }

    (() => {
        const toggle = document.getElementById('sidebar-toggle');
        const stateClass = 'opscore-sidebar-collapsed';

        if (localStorage.getItem('opscore-sidebar') === 'collapsed') {
            document.body.classList.add(stateClass);
            toggle.setAttribute('aria-expanded', 'false');
            toggle.setAttribute('aria-label', 'Expand sidebar');
        }

        toggle.addEventListener('click', () => {
            const isCollapsed = document.body.classList.toggle(stateClass);
            toggle.setAttribute('aria-expanded', String(!isCollapsed));
            toggle.setAttribute('aria-label', isCollapsed ? 'Expand sidebar' : 'Collapse sidebar');
            localStorage.setItem('opscore-sidebar', isCollapsed ? 'collapsed' : 'expanded');
        });
    })();
</script>
</body>
</html>
