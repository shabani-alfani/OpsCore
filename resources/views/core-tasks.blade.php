@php
    $now = now(config('tasks.timezone'));
    $deadline = $now->copy()->addHour();
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Core Task | OpsCore</title>
    <link rel="stylesheet" href="{{ asset('assets/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/plugins/fontawesome/css/all.min.css') }}">
    <style>
        * { box-sizing: border-box; }
        body { background: #f4f7ff; color: #17233c; font-family: Arial, sans-serif; margin: 0; }
        .sidebar { background: #101827; bottom: 0; color: #fff; display: flex; flex-direction: column; left: 0; padding: 0 18px 18px; position: fixed; top: 0; transition: transform .25s ease; width: 240px; z-index: 1040; }
        .brand { align-items: center; border-bottom: 1px solid #253247; color: #fff; display: flex; gap: 12px; margin: 0 -18px; min-height: 128px; padding: 22px; text-decoration: none; }
        .brand-icon { align-items: center; background: linear-gradient(145deg, #9b5cff, #5d51e8); border-radius: 18px; box-shadow: 0 12px 24px rgba(102, 79, 232, .22); display: flex; font-size: 22px; height: 56px; justify-content: center; width: 56px; }
        .brand-title { display: block; font-size: 24px; font-weight: 700; line-height: 1.1; }
        .brand-subtitle { color: #94a3b8; display: block; font-size: 7px; letter-spacing: .13em; margin-top: 7px; white-space: nowrap; }
        .section-title { color: #8492ab; font-size: 10px; font-weight: 700; letter-spacing: .18em; margin: 40px 10px 12px; }
        .nav { display: grid; gap: 6px; }
        .nav a { align-items: center; border-left: 4px solid transparent; border-radius: 12px; color: #b6c2d7; display: flex; font-size: 16px; font-weight: 600; gap: 13px; min-height: 58px; padding: 12px 14px; text-decoration: none; }
        .nav a i { font-size: 19px; width: 22px; }
        .nav a.active, .nav a:hover { background: #27334c; border-left-color: #8b5cf6; color: #fff; }
        .logout { margin-top: auto; }
        .logout button { background: transparent; border: 0; color: #fca5a5; cursor: pointer; padding: 10px 12px; text-align: left; width: 100%; }
        .topbar { align-items: center; background: #fff; display: flex; gap: 28px; height: 104px; left: 240px; padding: 0 28px; position: fixed; right: 0; top: 0; transition: left .25s ease; z-index: 1030; }
        .toggle { background: #2f55d4; border: 0; border-radius: 50%; color: #fff; cursor: pointer; height: 36px; width: 36px; }
        .topbar h1 { font-size: 28px; margin: 0; }
        main { margin-left: 240px; min-height: 100vh; padding: 136px 30px 30px; transition: margin-left .25s ease; width: calc(100% - 240px); }
        .priority-summary { display: grid; gap: 18px; grid-template-columns: repeat(4, minmax(0, 1fr)); margin-bottom: 24px; }
        .priority-card { background: linear-gradient(135deg, #fff 0%, #f7f9ff 100%); border-radius: 14px; box-shadow: 0 6px 14px rgba(41, 67, 128, .09); min-height: 118px; overflow: hidden; padding: 11px 14px; position: relative; }
        .priority-icon { align-items: center; border-radius: 13px; box-shadow: 0 6px 12px rgba(43, 65, 125, .16); color: #fff; display: flex; font-size: 17px; height: 38px; justify-content: center; width: 38px; }
        .priority-card h3 { font-size: 14px; margin: 7px 0 1px; position: relative; z-index: 1; }
        .priority-count { font-size: 20px; font-weight: 700; margin: 0; position: relative; z-index: 1; }
        .priority-count span { font-size: 10px; font-weight: 600; margin-left: 2px; }
        .priority-wave { bottom: -3px; height: 17px; left: 0; opacity: .44; position: absolute; width: 100%; }
        .priority-card.critical .priority-icon { background: linear-gradient(145deg, #ff4360, #fe7180); }
        .priority-card.critical .priority-count { color: #e63950; }
        .priority-card.high .priority-icon { background: linear-gradient(145deg, #ff9f36, #ffd260); }
        .priority-card.high .priority-count { color: #d97706; }
        .priority-card.medium .priority-icon { background: linear-gradient(145deg, #2d7ff9, #68a8ff); }
        .priority-card.medium .priority-count { color: #2563eb; }
        .priority-card.low .priority-icon { background: linear-gradient(145deg, #24b35f, #6ad874); }
        .priority-card.low .priority-count { color: #168b45; }
        .task-card { background: #fff; border-radius: 16px; box-shadow: 0 8px 28px rgba(27, 44, 91, .08); padding: 28px; }
        .task-card h2 { font-size: 24px; margin: 0; }
        .task-table th { color: #667085; font-size: 12px; letter-spacing: .04em; text-transform: uppercase; }
        .task-table td { vertical-align: middle; }
        .task-table { table-layout: fixed; width: 100%; }
        .task-table th, .task-table td { min-width: 0; overflow-wrap: anywhere; padding: 12px 8px; }
        .task-table th:nth-child(1), .task-table td:nth-child(1) { padding-left: 4px; padding-right: 4px; white-space: nowrap; width: 4%; }
        .task-table th:nth-child(2), .task-table td:nth-child(2) { width: 20%; }
        .task-table th:nth-child(3), .task-table td:nth-child(3), .task-table th:nth-child(4), .task-table td:nth-child(4) { width: 15%; }
        .task-table th:nth-child(5), .task-table td:nth-child(5), .task-table th:nth-child(6), .task-table td:nth-child(6) { width: 9%; }
        .task-table th:nth-child(7), .task-table td:nth-child(7) { width: 12%; }
        .task-table th:nth-child(8), .task-table td:nth-child(8) { width: 16%; }
        .task-code { color: #11b9d6; display: block; font-family: monospace; font-size: 12px; font-weight: 700; letter-spacing: .04em; margin-bottom: 5px; }
        .task-name { display: block; font-size: 15px; line-height: 1.3; }
        .task-description, .table-meta { color: #74839c; display: block; font-size: 12px; line-height: 1.35; margin-top: 5px; overflow-wrap: anywhere; }
        .deadline-overdue { color: #dc3545; }
        .deadline-on-track { color: #218c56; }
        .channel-name { color: #344054; display: block; font-size: 13px; font-weight: 600; }
        .badge-priority, .badge-status { border-radius: 999px; display: inline-block; font-size: 11px; font-weight: 700; padding: 5px 9px; }
        .badge-priority { color: #17233c; }
        .priority-low { background: #dbeafe; }
        .priority-medium { background: #fff3cd; }
        .priority-high { background: #fed7aa; }
        .priority-critical { background: #fecdd3; }
        .badge-status { background: #e6f7ed; color: #187843; }
        .badge-reminder { border-radius: 999px; display: inline-block; font-size: 10px; font-weight: 800; letter-spacing: .03em; padding: 5px 9px; white-space: nowrap; }
        .reminder-sent { background: #15803d; color: #fff; }
        .reminder-scheduled { background: #2563eb; color: #fff; }
        .reminder-pending { background: #b45309; color: #fff; }
        .reminder-failed { background: #dc2626; color: #fff; }
        .reminder-skipped, .reminder-no-channel { background: #475569; color: #fff; }
        .task-actions { white-space: nowrap; }
        .task-actions .btn { border-radius: 8px; margin-right: 4px; padding: 4px 7px; }
        .task-inline-actions { margin-top: 9px; }
        .task-details { display: grid; gap: 16px 24px; grid-template-columns: repeat(2, minmax(0, 1fr)); margin: 0; }
        .task-details div { min-width: 0; }
        .task-details dt { color: #667085; font-size: 12px; font-weight: 700; margin-bottom: 4px; text-transform: uppercase; }
        .task-details dd { color: #17233c; margin: 0; overflow-wrap: anywhere; }
        .modal-content { border: 0; border-radius: 16px; }
        .task-modal-dialog { --bs-modal-width: 860px; }
        /* Keep the task dialog entirely inside the workspace area on desktop. */
        #createTaskModal, #viewTaskModal, #sendTaskReminderModal { left: 240px; width: calc(100% - 240px); }
        .modal-header { border-bottom: 1px solid #edf0f5; padding: 24px 28px 16px; }
        .modal-body { padding: 22px 28px; }
        .modal-footer { border-top: 1px solid #edf0f5; padding: 16px 28px 24px; }
        .modal-subtitle { color: #667085; font-size: 14px; margin: 5px 0 0; }
        .field-label { color: #344054; font-size: 13px; font-weight: 700; margin-bottom: 7px; }
        .timezone { align-items: end; color: #667085; display: flex; font-size: 12px; padding-bottom: 8px; }
        body.collapsed .sidebar { transform: translateX(-240px); }
        body.collapsed .topbar { left: 0; }
        body.collapsed main { margin-left: 0; width: 100%; }
        body.collapsed #createTaskModal, body.collapsed #viewTaskModal, body.collapsed #sendTaskReminderModal { left: 0; width: 100%; }
        body.collapsed .toggle i { transform: rotate(180deg); }
        .toggle i { transition: transform .25s ease; }
        @media (max-width: 767px) {
            .sidebar { position: static; width: 100%; }
            .topbar { left: 0; position: static; }
            main { margin-left: 0; padding: 24px 14px; width: 100%; }
            .priority-summary { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            #createTaskModal, #viewTaskModal, #sendTaskReminderModal { left: 0; width: 100%; }
            .task-card { padding: 20px; }
            .modal-header, .modal-body, .modal-footer { padding-left: 18px; padding-right: 18px; }
            .task-details { grid-template-columns: 1fr; }
        }
        @media (min-width: 768px) and (max-width: 1100px) {
            .priority-summary { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
    </style>
</head>
<body>
    @include("partials.opscore-sidebar")

    <header class="topbar"><button id="sidebar-toggle" class="toggle" type="button" aria-label="Collapse sidebar" aria-expanded="true"><i class="fas fa-chevron-left"></i></button><h1>Core Task</h1></header>

    <main>
        <section class="priority-summary" aria-label="Task priority summary">
            <article class="priority-card critical"><div class="priority-icon"><i class="fas fa-exclamation"></i></div><h3>Critical</h3><p class="priority-count">{{ $priorityCounts['critical'] }}<span>Tasks</span></p><svg class="priority-wave" viewBox="0 0 300 40" preserveAspectRatio="none" aria-hidden="true"><path d="M0,31 C25,5 45,35 73,18 C100,2 126,37 153,21 C179,6 201,35 226,16 C253,1 276,31 300,10 L300,40 L0,40 Z" fill="#ff5069"/></svg></article>
            <article class="priority-card high"><div class="priority-icon"><i class="fas fa-arrow-up"></i></div><h3>High</h3><p class="priority-count">{{ $priorityCounts['high'] }}<span>Tasks</span></p><svg class="priority-wave" viewBox="0 0 300 40" preserveAspectRatio="none" aria-hidden="true"><path d="M0,31 C25,5 45,35 73,18 C100,2 126,37 153,21 C179,6 201,35 226,16 C253,1 276,31 300,10 L300,40 L0,40 Z" fill="#f59e0b"/></svg></article>
            <article class="priority-card medium"><div class="priority-icon"><i class="fas fa-equals"></i></div><h3>Medium</h3><p class="priority-count">{{ $priorityCounts['medium'] }}<span>Tasks</span></p><svg class="priority-wave" viewBox="0 0 300 40" preserveAspectRatio="none" aria-hidden="true"><path d="M0,31 C25,5 45,35 73,18 C100,2 126,37 153,21 C179,6 201,35 226,16 C253,1 276,31 300,10 L300,40 L0,40 Z" fill="#3b82f6"/></svg></article>
            <article class="priority-card low"><div class="priority-icon"><i class="fas fa-arrow-down"></i></div><h3>Low</h3><p class="priority-count">{{ $priorityCounts['low'] }}<span>Tasks</span></p><svg class="priority-wave" viewBox="0 0 300 40" preserveAspectRatio="none" aria-hidden="true"><path d="M0,31 C25,5 45,35 73,18 C100,2 126,37 153,21 C179,6 201,35 226,16 C253,1 276,31 300,10 L300,40 L0,40 Z" fill="#22c55e"/></svg></article>
        </section>
        <section class="task-card">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
                <div><h2>Tasks</h2><p class="text-muted mb-0">Plan, schedule, and track operational work.</p></div>
                <button id="open-create-task" class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#createTaskModal"><i class="fas fa-plus me-1"></i>Create Task</button>
            </div>
            <div id="empty-tasks" @class(['d-none' => $tasks->isNotEmpty(), 'text-center text-muted py-5' => true])>No tasks have been created yet.</div>
            <div id="task-table-wrap" @class(['d-none' => $tasks->isEmpty(), 'table-responsive' => true])>
                <table class="table task-table mb-0"><thead><tr><th>S/N</th><th>Task</th><th>Schedule</th><th>Deadline</th><th>Priority</th><th>Status</th><th>Reminder</th><th>Action</th></tr></thead><tbody id="task-list">
                    @foreach ($tasks as $task)
                        @php
                            $scheduledAt = $task->scheduled_at->timezone(config('tasks.timezone'));
                            $deadlineAt = $task->deadline_at->timezone(config('tasks.timezone'));
                            $isOverdue = $task->status === 'pending' && $deadlineAt->isPast();
                        @endphp
                        <tr data-task-id="{{ $task->id }}">
                            <td class="task-serial">{{ $loop->iteration }}</td>
                            <td><span class="task-code">TSK-{{ str_pad((string) $task->id, 6, '0', STR_PAD_LEFT) }}</span><strong class="task-name">{{ $task->title }}</strong></td>
                            <td><strong>{{ $scheduledAt->format('Y-m-d H:i') }}</strong><span class="table-meta">{{ config('tasks.timezone') }}</span></td>
                            <td><strong>{{ $deadlineAt->format('Y-m-d H:i') }}</strong><span @class(['table-meta', 'deadline-overdue' => $isOverdue, 'deadline-on-track' => ! $isOverdue])>{{ $isOverdue ? 'Overdue' : 'On schedule' }}</span></td>
                            <td><span class="badge-priority priority-{{ $task->priority }}">{{ strtoupper($task->priority) }}</span></td>
                            <td><span class="badge-status">{{ strtoupper($task->status) }}</span></td>
                            <td><span class="badge-reminder reminder-{{ strtolower(str_replace(' ', '-', $task->reminderStatus())) }}">{{ $task->reminderStatus() }}</span></td>
                            <td class="task-actions"><button type="button" class="btn btn-sm btn-outline-success" data-task-action="reminder" data-task-id="{{ $task->id }}" aria-label="Send reminder" title="Send reminder"><i class="fas fa-bell"></i></button><button type="button" class="btn btn-sm btn-outline-secondary" data-task-action="view" data-task-id="{{ $task->id }}" aria-label="View task"><i class="fas fa-eye"></i></button><button type="button" class="btn btn-sm btn-outline-primary" data-task-action="edit" data-task-id="{{ $task->id }}" aria-label="Edit task"><i class="fas fa-pen"></i></button><button type="button" class="btn btn-sm btn-outline-danger" data-task-action="delete" data-task-id="{{ $task->id }}" aria-label="Delete task"><i class="fas fa-trash"></i></button></td>
                        </tr>
                    @endforeach
                </tbody></table>
            </div>
        </section>
    </main>

    <div class="modal fade" id="createTaskModal" tabindex="-1" aria-labelledby="createTaskModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable task-modal-dialog">
            <form id="create-task-form" class="modal-content" action="{{ route('tasks.store') }}" method="POST" novalidate>
                @csrf
                <div class="modal-header align-items-start"><div><h5 class="modal-title" id="createTaskModalLabel">Register New Task</h5><p id="task-modal-subtitle" class="modal-subtitle">Register a task with date, time, deadline, channels, recurrence, and escalation data.</p></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-5 field-group"><label class="field-label" for="title">Task title</label><input id="title" name="title" class="form-control" placeholder="Prepare monthly report" required><div class="invalid-feedback"></div></div>
                        <div class="col-md-7 field-group"><label class="field-label" for="description">Task description</label><textarea id="description" name="description" class="form-control" rows="3" placeholder="Add context, expected outcome, and relevant links."></textarea><div class="invalid-feedback"></div></div>
                        <div class="col-md-4 field-group"><label class="field-label" for="recipient_email">Recipient email</label><input id="recipient_email" name="recipient_email" type="email" class="form-control" placeholder="user@example.com"><div class="invalid-feedback"></div></div>
                        <div class="col-md-3 field-group"><label class="field-label" for="recipient_phone">Recipient phone</label><input id="recipient_phone" name="recipient_phone" type="tel" class="form-control" placeholder="+255712345678"><div class="invalid-feedback"></div></div>
                        <div class="col-md-5"><label class="field-label">Task date/time</label><div class="row g-2"><div class="col-7 field-group"><input name="task_date" type="date" class="form-control" value="{{ $now->format('Y-m-d') }}" required><div class="invalid-feedback"></div></div><div class="col-5 field-group"><input name="task_time" type="time" class="form-control" value="{{ $now->format('H:i') }}" required><div class="invalid-feedback"></div></div></div></div>
                        <div class="col-md-5"><label class="field-label">Deadline date/time</label><div class="row g-2"><div class="col-7 field-group"><input name="deadline_date" type="date" class="form-control" value="{{ $deadline->format('Y-m-d') }}" required><div class="invalid-feedback"></div></div><div class="col-5 field-group"><input name="deadline_time" type="time" class="form-control" value="{{ $deadline->format('H:i') }}" required><div class="invalid-feedback"></div></div></div></div>
                        <div class="col-md-3 field-group"><label class="field-label" for="priority">Priority</label><select id="priority" name="priority" class="form-select"><option value="low">LOW</option><option value="medium" selected>MEDIUM</option><option value="high">HIGH</option><option value="critical">CRITICAL</option></select><div class="invalid-feedback"></div></div>
                        <div class="col-md-2 field-group"><label class="field-label" for="status">Status</label><input id="status" name="status" class="form-control" value="PENDING" readonly><div class="invalid-feedback"></div></div>
                        <div class="col-md-3 field-group"><label class="field-label" for="recurrence">Repeat</label><select id="recurrence" name="recurrence" class="form-select"><option value="none" selected>NONE</option><option value="daily">DAILY</option><option value="weekly">WEEKLY</option><option value="monthly">MONTHLY</option><option value="yearly">YEARLY</option></select><div class="invalid-feedback"></div></div>
                        <div class="col-md-2 field-group"><label class="field-label" for="repeat_interval">Every</label><input id="repeat_interval" name="repeat_interval" type="number" min="1" class="form-control" value="1" disabled><div class="invalid-feedback"></div></div>
                        <div class="col-md-3 field-group"><label class="field-label" for="repeat_until">Repeat until</label><input id="repeat_until" name="repeat_until" type="date" class="form-control" disabled><div class="invalid-feedback"></div></div>
                        <div class="col-md-2 timezone">TZ: {{ config('tasks.timezone') }}</div>
                        <div class="col-md-3"><div class="form-check form-switch pt-2"><input id="email_enabled" name="email_enabled" value="1" class="form-check-input" type="checkbox"><label class="form-check-label" for="email_enabled">Email</label></div></div>
                        <div class="col-md-3"><div class="form-check form-switch pt-2"><input id="sms_enabled" name="sms_enabled" value="1" class="form-check-input" type="checkbox"><label class="form-check-label" for="sms_enabled">SMS</label></div></div>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button id="create-task-submit" type="submit" class="btn btn-primary">Create Task</button></div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="viewTaskModal" tabindex="-1" aria-labelledby="viewTaskModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable task-modal-dialog">
            <div class="modal-content"><div class="modal-header"><h5 class="modal-title" id="viewTaskModalLabel">Task details</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body"><dl id="task-details" class="task-details"></dl></div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button></div></div>
        </div>
    </div>

    <div class="modal fade" id="sendTaskReminderModal" tabindex="-1" aria-labelledby="sendTaskReminderModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form id="send-task-reminder-form" class="modal-content" novalidate>
                @csrf
                <div class="modal-header"><div><h5 class="modal-title" id="sendTaskReminderModalLabel">Send task reminder</h5><p class="modal-subtitle">Choose the delivery channel. The task recipient is prefilled and can be changed.</p></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body"><div class="row g-3"><div class="col-md-4"><label class="field-label" for="reminder_channel">Channel</label><select id="reminder_channel" name="channel" class="form-select"><option value="EMAIL">Email</option><option value="SMS">SMS</option></select></div><div class="col-md-8 field-group"><label class="field-label" for="reminder_recipient">Recipient</label><input id="reminder_recipient" name="recipient" class="form-control" required><div id="reminder-recipient-help" class="form-text">The registered task recipient is prefilled.</div><div class="invalid-feedback"></div></div></div></div>
                <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button id="send-task-reminder-submit" type="submit" class="btn btn-success"><i class="fas fa-paper-plane me-1"></i>Send reminder</button></div>
            </form>
        </div>
    </div>

    <script src="{{ asset('assets/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('assets/plugins/sweetalert/sweetalert2.all.min.js') }}"></script>
    <script>
        const sidebarToggle = document.getElementById('sidebar-toggle');
        sidebarToggle.addEventListener('click', () => { const collapsed = document.body.classList.toggle('collapsed'); sidebarToggle.setAttribute('aria-expanded', String(!collapsed)); sidebarToggle.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar'); });

        const taskForm = document.getElementById('create-task-form');
        const taskModal = new bootstrap.Modal(document.getElementById('createTaskModal'));
        const viewTaskModal = new bootstrap.Modal(document.getElementById('viewTaskModal'));
        const taskReminderModal = new bootstrap.Modal(document.getElementById('sendTaskReminderModal'));
        const taskReminderForm = document.getElementById('send-task-reminder-form');
        const taskReminderSubmit = document.getElementById('send-task-reminder-submit');
        const taskSubmit = document.getElementById('create-task-submit');
        const recurrence = document.getElementById('recurrence');
        const repeatInterval = document.getElementById('repeat_interval');
        const repeatUntil = document.getElementById('repeat_until');
        const pageAlert = @json(session('swal'));
        const taskBaseUrl = @json(url('/tasks'));
        const taskList = document.getElementById('task-list');

        const toggleRecurrenceFields = () => { const disabled = recurrence.value === 'none'; repeatInterval.disabled = disabled; repeatUntil.disabled = disabled; };
        recurrence.addEventListener('change', toggleRecurrenceFields);

        const clearErrors = () => { taskForm.querySelectorAll('.is-invalid').forEach((element) => element.classList.remove('is-invalid')); taskForm.querySelectorAll('.invalid-feedback').forEach((element) => element.textContent = ''); };
        const showErrors = (errors) => { Object.entries(errors).forEach(([field, messages]) => { const input = taskForm.querySelector(`[name="${field}"]`); if (!input) return; input.classList.add('is-invalid'); const feedback = input.closest('.field-group')?.querySelector('.invalid-feedback'); if (feedback) feedback.textContent = messages[0]; }); };
        const reindexTaskSerials = () => document.querySelectorAll('#task-list .task-serial').forEach((cell, index) => { cell.textContent = String(index + 1); });
        const createActionButton = (action, label, buttonClass, iconClass, taskId) => {
            const button = document.createElement('button');
            button.type = 'button'; button.className = `btn btn-sm ${buttonClass}`; button.dataset.taskAction = action; button.dataset.taskId = taskId; button.setAttribute('aria-label', label);
            button.title = label;
            const icon = document.createElement('i'); icon.className = iconClass; button.appendChild(icon);
            return button;
        };
        const createTaskRow = (task) => {
            const row = document.createElement('tr'); row.dataset.taskId = task.id;
            const serial = document.createElement('td'); serial.className = 'task-serial'; row.appendChild(serial);
            const title = document.createElement('td'); const reference = document.createElement('span'); reference.className = 'task-code'; reference.textContent = task.reference; const titleText = document.createElement('strong'); titleText.className = 'task-name'; titleText.textContent = task.title; title.append(reference, titleText); row.appendChild(title);
            const scheduled = document.createElement('td'); const scheduledDate = document.createElement('strong'); scheduledDate.textContent = task.scheduled_at; const scheduledTimezone = document.createElement('span'); scheduledTimezone.className = 'table-meta'; scheduledTimezone.textContent = task.scheduled_timezone; scheduled.append(scheduledDate, scheduledTimezone); row.appendChild(scheduled);
            const deadline = document.createElement('td'); const deadlineDate = document.createElement('strong'); deadlineDate.textContent = task.deadline_at; const deadlineState = document.createElement('span'); deadlineState.className = `table-meta ${task.deadline_state === 'Overdue' ? 'deadline-overdue' : 'deadline-on-track'}`; deadlineState.textContent = task.deadline_state; deadline.append(deadlineDate, deadlineState); row.appendChild(deadline);
            const priority = document.createElement('td'); const priorityBadge = document.createElement('span'); priorityBadge.className = `badge-priority priority-${task.priority_value}`; priorityBadge.textContent = task.priority; priority.appendChild(priorityBadge); row.appendChild(priority);
            const status = document.createElement('td'); const statusBadge = document.createElement('span'); statusBadge.className = 'badge-status'; statusBadge.textContent = task.status; status.appendChild(statusBadge); row.appendChild(status);
            const reminder = document.createElement('td'); const reminderBadge = document.createElement('span'); reminderBadge.className = `badge-reminder reminder-${task.reminder_status.toLowerCase().replaceAll(' ', '-')}`; reminderBadge.textContent = task.reminder_status; reminder.appendChild(reminderBadge); row.appendChild(reminder);
            const actions = document.createElement('td'); actions.className = 'task-actions'; actions.append(createActionButton('reminder', 'Send reminder', 'btn-outline-success', 'fas fa-bell', task.id), createActionButton('view', 'View task', 'btn-outline-secondary', 'fas fa-eye', task.id), createActionButton('edit', 'Edit task', 'btn-outline-primary', 'fas fa-pen', task.id), createActionButton('delete', 'Delete task', 'btn-outline-danger', 'fas fa-trash', task.id)); row.appendChild(actions);
            return row;
        };
        const addTaskRow = (task) => { taskList.prepend(createTaskRow(task)); reindexTaskSerials(); document.getElementById('empty-tasks').classList.add('d-none'); document.getElementById('task-table-wrap').classList.remove('d-none'); };
        const replaceTaskRow = (task) => { const row = taskList.querySelector(`tr[data-task-id="${task.id}"]`); if (row) row.replaceWith(createTaskRow(task)); reindexTaskSerials(); };
        const fetchTask = async (taskId) => { const response = await fetch(`${taskBaseUrl}/${taskId}`, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }); const payload = await response.json(); if (!response.ok) throw new Error(payload.message || 'Unable to load task details.'); return payload.task; };
        const prepareCreateTask = () => { clearErrors(); taskForm.reset(); taskForm.dataset.mode = 'create'; taskForm.action = taskBaseUrl; document.getElementById('createTaskModalLabel').textContent = 'Register New Task'; document.getElementById('task-modal-subtitle').textContent = 'Register a task with date, time, deadline, channels, recurrence, and escalation data.'; taskSubmit.textContent = 'Create Task'; toggleRecurrenceFields(); };
        const showTaskDetails = (task) => {
            const deliveryHistory = task.notifications.length ? task.notifications.map((notification) => `${notification.type}: ${notification.channel} ${notification.delivery_status} (${notification.recipient})`).join(' · ') : 'No reminders sent yet';
            const detailItems = [['Task title', task.title], ['Description', task.description || '—'], ['Scheduled', task.scheduled_at], ['Deadline', task.deadline_at], ['Priority', task.priority], ['Status', task.status], ['Reminder', task.reminder_status], ['Reminder sent', task.scheduled_reminder_sent_at || 'Not sent yet'], ['Deadline escalation', task.deadline_escalation_sent_at || 'Not sent yet'], ['Repeat', task.recurrence.toUpperCase()], ['Repeat interval', task.repeat_interval || '—'], ['Repeat until', task.repeat_until || '—'], ['Recipient email', task.recipient_email || '—'], ['Recipient phone', task.recipient_phone || '—'], ['Notifications', [task.email_enabled ? 'Email' : null, task.sms_enabled ? 'SMS' : null].filter(Boolean).join(', ') || 'None'], ['Delivery history', deliveryHistory]];
            const details = document.getElementById('task-details'); details.replaceChildren(); detailItems.forEach(([label, value]) => { const item = document.createElement('div'); const term = document.createElement('dt'); const description = document.createElement('dd'); term.textContent = label; description.textContent = value; item.append(term, description); details.appendChild(item); }); viewTaskModal.show();
        };
        const editTask = async (taskId) => {
            try {
                const task = await fetchTask(taskId); clearErrors(); taskForm.reset();
                Object.entries({ title: task.title, description: task.description || '', recipient_email: task.recipient_email || '', recipient_phone: task.recipient_phone || '', task_date: task.task_date, task_time: task.task_time, deadline_date: task.deadline_date, deadline_time: task.deadline_time, priority: task.priority_value, status: task.status, recurrence: task.recurrence, repeat_interval: task.repeat_interval || 1, repeat_until: task.repeat_until || '' }).forEach(([name, value]) => { taskForm.elements[name].value = value; });
                taskForm.elements.email_enabled.checked = task.email_enabled; taskForm.elements.sms_enabled.checked = task.sms_enabled; taskForm.dataset.mode = 'edit'; taskForm.action = `${taskBaseUrl}/${task.id}`; document.getElementById('createTaskModalLabel').textContent = 'Update Task'; document.getElementById('task-modal-subtitle').textContent = 'Update the task details, schedule, and notification settings.'; taskSubmit.textContent = 'Update Task'; toggleRecurrenceFields(); taskModal.show();
            } catch (error) { Swal.fire({ icon: 'error', title: 'Unable to open task', text: error.message || 'Please try again.', confirmButtonColor: '#2f55d4' }); }
        };
        const deleteTask = async (taskId) => {
            const confirmation = await Swal.fire({ icon: 'warning', title: 'Delete this task?', text: 'This action cannot be undone.', showCancelButton: true, confirmButtonText: 'Delete task', confirmButtonColor: '#dc3545', cancelButtonColor: '#6c757d' });
            if (!confirmation.isConfirmed) return;
            try {
                const response = await fetch(`${taskBaseUrl}/${taskId}`, { method: 'DELETE', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': taskForm.querySelector('[name="_token"]').value } });
                const payload = await response.json(); if (!response.ok) throw new Error(payload.message || 'Unable to delete task.');
                taskList.querySelector(`tr[data-task-id="${taskId}"]`)?.remove(); reindexTaskSerials();
                if (!taskList.children.length) { document.getElementById('empty-tasks').classList.remove('d-none'); document.getElementById('task-table-wrap').classList.add('d-none'); }
                Swal.fire({ icon: 'success', title: 'Task deleted', text: payload.message, timer: 1800, showConfirmButton: false });
            } catch (error) { Swal.fire({ icon: 'error', title: 'Unable to delete task', text: error.message || 'Please try again.', confirmButtonColor: '#2f55d4' }); }
        };

        const updateReminderRecipient = () => {
            const isEmail = taskReminderForm.elements.channel.value === 'EMAIL';
            taskReminderForm.elements.recipient.value = isEmail ? taskReminderForm.dataset.email : taskReminderForm.dataset.phone;
            document.getElementById('reminder-recipient-help').textContent = `Registered ${isEmail ? 'email' : 'phone number'} is prefilled. Clear it only to use another recipient.`;
        };
        const openTaskReminder = async (taskId) => {
            const task = await fetchTask(taskId); taskReminderForm.reset(); taskReminderForm.action = `${taskBaseUrl}/${task.id}/reminders`; taskReminderForm.dataset.email = task.recipient_email || ''; taskReminderForm.dataset.phone = task.recipient_phone || '';
            taskReminderForm.elements.channel.value = task.email_enabled && task.recipient_email ? 'EMAIL' : 'SMS'; updateReminderRecipient(); taskReminderModal.show();
        };
        taskReminderForm.elements.channel.addEventListener('change', updateReminderRecipient);

        if (pageAlert) Swal.fire({ confirmButtonColor: '#2f55d4', ...pageAlert });
        document.getElementById('open-create-task').addEventListener('click', prepareCreateTask);
        taskList.addEventListener('click', async (event) => {
            const button = event.target.closest('[data-task-action]'); if (!button) return;
            const { taskAction, taskId } = button.dataset;
            if (taskAction === 'view') { try { showTaskDetails(await fetchTask(taskId)); } catch (error) { Swal.fire({ icon: 'error', title: 'Unable to open task', text: error.message || 'Please try again.', confirmButtonColor: '#2f55d4' }); } }
            if (taskAction === 'reminder') { try { await openTaskReminder(taskId); } catch (error) { Swal.fire({ icon: 'error', title: 'Unable to open reminder', text: error.message || 'Please try again.', confirmButtonColor: '#2f55d4' }); } }
            if (taskAction === 'edit') await editTask(taskId);
            if (taskAction === 'delete') await deleteTask(taskId);
        });

        taskForm.addEventListener('submit', async (event) => {
            event.preventDefault(); clearErrors(); const editing = taskForm.dataset.mode === 'edit'; taskSubmit.disabled = true; taskSubmit.textContent = editing ? 'Updating...' : 'Creating...';
            try {
                const formData = new FormData(taskForm); if (editing) formData.set('_method', 'PUT');
                const response = await fetch(taskForm.action, { method: 'POST', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: formData });
                const payload = await response.json();
                if (response.status === 422) {
                    showErrors(payload.errors);
                    const firstError = Object.values(payload.errors).flat()[0] || 'Review the highlighted task fields.';
                    Swal.fire({ icon: 'error', title: editing ? 'Task was not updated' : 'Task was not created', text: firstError, confirmButtonColor: '#2f55d4' });
                    return;
                }
                if (!response.ok) throw new Error(payload.message || 'Unable to save task.');
                if (editing) replaceTaskRow(payload.task); else addTaskRow(payload.task); taskModal.hide(); taskForm.reset(); toggleRecurrenceFields();
                Swal.fire({ icon: 'success', title: editing ? 'Task updated' : 'Task created', text: payload.message, timer: 2200, showConfirmButton: false });
            } catch (error) { Swal.fire({ icon: 'error', title: editing ? 'Unable to update task' : 'Unable to create task', text: error.message || 'Please try again.', confirmButtonColor: '#2f55d4' }); }
            finally { taskSubmit.disabled = false; taskSubmit.textContent = editing ? 'Update Task' : 'Create Task'; }
        });

        taskReminderForm.addEventListener('submit', async (event) => {
            event.preventDefault(); const recipient = taskReminderForm.elements.recipient; recipient.classList.remove('is-invalid');
            if (!recipient.value.trim()) { recipient.classList.add('is-invalid'); recipient.closest('.field-group').querySelector('.invalid-feedback').textContent = 'Choose a recipient before sending.'; return; }
            taskReminderSubmit.disabled = true; taskReminderSubmit.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Sending…';
            let reminderProgress = 10; let reminderProgressTimer = null;
            const renderReminderProgress = () => { const bar = document.getElementById('task-reminder-progress-bar'), label = document.getElementById('task-reminder-progress-label'); if (bar) bar.style.width = `${reminderProgress}%`; if (label) label.textContent = `${reminderProgress}%`; };
            Swal.fire({ title: 'Sending reminder…', html: '<p class="mb-3 text-muted">Please wait while the reminder is sent.</p><div class="progress" style="height:10px"><div id="task-reminder-progress-bar" class="progress-bar progress-bar-striped progress-bar-animated bg-success" style="width:10%"></div></div><div id="task-reminder-progress-label" class="mt-2 fw-bold text-success">10%</div>', showConfirmButton: false, allowOutsideClick: false, allowEscapeKey: false, didOpen: () => { reminderProgressTimer = window.setInterval(() => { reminderProgress = Math.min(90, reminderProgress + Math.max(2, Math.round((90 - reminderProgress) / 4))); renderReminderProgress(); }, 280); } });
            try {
                const response = await fetch(taskReminderForm.action, { method: 'POST', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: new FormData(taskReminderForm) }); const payload = await response.json();
                if (reminderProgressTimer) { clearInterval(reminderProgressTimer); reminderProgressTimer = null; } reminderProgress = 100; renderReminderProgress(); await new Promise((resolve) => setTimeout(resolve, 180));
                if (!response.ok) throw new Error(payload.errors ? Object.values(payload.errors).flat()[0] : payload.message || 'Unable to send reminder.');
                taskReminderModal.hide(); replaceTaskRow(payload.task); const sent = payload.notification.delivery_status === 'SENT';
                Swal.fire({ icon: sent ? 'success' : payload.notification.delivery_status === 'SKIPPED' ? 'warning' : 'error', title: sent ? 'Reminder sent successfully' : 'Reminder not sent', text: payload.message, confirmButtonColor: '#2f55d4' });
            } catch (error) { Swal.fire({ icon: 'error', title: 'Reminder failed', text: error.message || 'Please try again.', confirmButtonColor: '#2f55d4' }); }
            finally { if (reminderProgressTimer) clearInterval(reminderProgressTimer); taskReminderSubmit.disabled = false; taskReminderSubmit.innerHTML = '<i class="fas fa-paper-plane me-1"></i>Send reminder'; }
        });
    </script>
</body>
</html>
