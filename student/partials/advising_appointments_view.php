<?php
declare(strict_types=1);

$advisorOptions = [];
foreach ($advisors as $advisor) {
	$advisorOptions[] = [
		'id' => (int) $advisor['faculty_ID'],
		'name' => trim((string) (($advisor['faculty_Rank'] ?? '') . ' ' . $advisor['advisor_Name'])),
		'departments' => (string) ($advisor['departments'] ?? ''),
	];
}
$hasFilteredAppointments = count($filteredAppointments) > 0;
?>
<style>
.student-advising { --adv-navy:#102d53; --adv-blue:#1260ae; --adv-border:#d5e0ef; color:#172d4f; }
.student-advising, .student-advising * { box-sizing:border-box; }
.student-advising-heading { margin:0 0 18px; }
.student-advising-heading p { margin:7px 0 0; color:#526985; }
.student-advising-grid { display:grid; grid-template-columns:minmax(300px,.88fr) minmax(0,1fr); gap:18px; align-items:stretch; }
.student-advising-panel { min-width:0; overflow:hidden; background:#fff; border:1px solid var(--adv-border); border-radius:14px; box-shadow:0 3px 12px rgba(21,48,83,.06); }
.student-advising-panel > h2 { margin:0; padding:15px 19px; background:var(--adv-navy); color:#fff; font-size:19px; line-height:1.25; }
.student-advising-panel-body { padding:18px; }
.student-advising-form { display:grid; gap:14px; }
.student-advising-field { min-width:0; }
.student-advising-field label { display:block; margin:0 0 6px; color:#203d62; font-size:14px; font-weight:700; }
.student-advising-field input, .student-advising-field select, .student-advising-field textarea { width:100%; min-height:43px; padding:9px 12px; border:1px solid #bac9dc; border-radius:8px; background:#fff; color:#152b49; font:inherit; font-size:15px; }
.student-advising-field textarea { min-height:82px; resize:vertical; }
.student-advising-field input:focus, .student-advising-field select:focus, .student-advising-field textarea:focus { outline:3px solid rgba(18,96,174,.18); border-color:var(--adv-blue); }
.student-advising-required { color:#a62020; }
.student-advising-help { min-height:1.25em; margin:5px 0 0; color:#596f8b; font-size:12px; }
.student-advising-count { text-align:right; margin:3px 0 0; color:#596f8b; font-size:12px; }
.student-advising-actions { display:flex; flex-wrap:wrap; gap:10px; margin-top:2px; }
.student-advising-actions .btn { min-height:44px; }
.student-advising-empty { border:1px solid #e4b4b0; border-radius:9px; background:#fff7f6; color:#8f2924; padding:12px 14px; line-height:1.45; }
.student-advising-notice { margin:0 0 15px; }
.student-appt-filters { display:flex; flex-wrap:wrap; gap:7px; margin-bottom:14px; }
.student-appt-filter { display:inline-flex; min-height:39px; align-items:center; justify-content:center; padding:7px 14px; border:1px solid #cbd7e6; border-radius:8px; background:#fff; color:#17375e; font-weight:700; text-decoration:none; }
.student-appt-filter[aria-current="page"] { border-color:#0d4d91; background:#0d4d91; color:#fff; }
.student-appt-table-wrap { overflow-x:auto; border:1px solid #e0e7f0; border-radius:9px; }
.student-appt-table { width:100%; border-collapse:collapse; font-size:14px; }
.student-appt-table th { padding:11px 12px; text-align:left; background:#edf2f8; color:#193454; font-weight:750; white-space:nowrap; }
.student-appt-table td { padding:12px; border-top:1px solid #e4eaf2; vertical-align:top; }
.student-appt-table tbody tr:nth-child(even) { background:#f8fafd; }
.student-appt-date { min-width:148px; white-space:nowrap; }
.student-appt-date strong, .student-appt-date span { display:block; }
.student-appt-date span { margin-top:3px; color:#5c7089; }
.student-appt-reason { min-width:130px; max-width:260px; overflow-wrap:anywhere; }
.student-appt-status { display:inline-flex; border-radius:999px; padding:5px 10px; font-size:12px; font-weight:750; white-space:nowrap; }
.student-appt-status--pending { background:#fff4d8; color:#765300; }
.student-appt-status--scheduled { background:#e3f0ff; color:#124e8d; }
.student-appt-status--completed { background:#e4f5e9; color:#176038; }
.student-appt-status--cancelled, .student-appt-status--denied { background:#fde8e7; color:#982d28; }
.student-appt-empty { padding:18px; border:1px dashed #bfcede; border-radius:9px; color:#586d88; text-align:center; }
.student-appt-response { margin-top:5px; color:#667991; font-size:12px; }
@media (max-width:900px) { .student-advising-grid { grid-template-columns:1fr; } }
@media (max-width:560px) {
	.student-advising-panel-body { padding:14px; }
	.student-advising-panel > h2 { padding:13px 15px; font-size:17px; }
	.student-advising-actions { display:grid; grid-template-columns:1fr; }
	.student-advising-actions .btn { width:100%; }
	.student-appt-table, .student-appt-table tbody, .student-appt-table tr, .student-appt-table td { display:block; width:100%; }
	.student-appt-table thead { position:absolute; width:1px; height:1px; padding:0; margin:-1px; overflow:hidden; clip:rect(0,0,0,0); white-space:nowrap; border:0; }
	.student-appt-table tbody tr { padding:10px 12px; border-top:1px solid #e1e8f0; }
	.student-appt-table td { display:grid; grid-template-columns:105px minmax(0,1fr); gap:8px; padding:5px 0; border:0; }
	.student-appt-table td::before { content:attr(data-label); color:#596e88; font-size:12px; font-weight:750; }
	.student-appt-date { min-width:0; white-space:normal; }
	.student-appt-reason { max-width:none; }
}
</style>

<main class="student-advising">
	<header class="student-advising-heading">
		<p>Schedule a new advising appointment and view your existing appointments.</p>
	</header>

	<div class="student-advising-grid">
		<section class="student-advising-panel" aria-labelledby="schedule-appointment-title">
			<h2 id="schedule-appointment-title">Schedule an Appointment</h2>
			<div class="student-advising-panel-body">
				<?php if (!$advisors): ?>
					<div class="student-advising-empty" role="status">No eligible advisor is assigned to your account yet. Contact the Registrar’s Office for help with an advisor assignment.</div>
				<?php elseif ($hasActiveRequest): ?>
					<div class="student-advising-empty" role="status">You already have a pending or scheduled appointment. You can request another after it is completed, denied, or cancelled.</div>
				<?php else: ?>
				<form class="student-advising-form" method="post" action="advisor_appointment.php">
					<?= csrf_field() ?>
					<div class="student-advising-field">
						<label for="advisor-id">Select Advisor <span class="student-advising-required" aria-hidden="true">*</span></label>
						<select id="advisor-id" name="advisor_ID" required>
							<?php foreach ($advisorOptions as $index => $advisor): ?>
								<option value="<?= (int)$advisor['id'] ?>" <?= $index === 0 ? 'selected' : '' ?>><?= e($advisor['name'] . ($advisor['departments'] !== '' ? ' (' . $advisor['departments'] . ')' : '')) ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="student-advising-field">
						<label for="appointment-date">Appointment Date <span class="student-advising-required" aria-hidden="true">*</span></label>
						<input id="appointment-date" type="date" name="appointment_date" min="<?= e(date('Y-m-d')) ?>" required>
					</div>
					<div class="student-advising-field">
						<label for="appointment-time">Available Times <span class="student-advising-required" aria-hidden="true">*</span></label>
						<select id="appointment-time" name="appointment_time" required disabled>
							<option value="">Select a date first</option>
						</select>
						<p class="student-advising-help" id="appointment-time-help" aria-live="polite">Choose a date to see times from your advisor’s published availability.</p>
					</div>
					<div class="student-advising-field">
						<label for="appointment-reason">Reason for Appointment <span class="student-advising-required" aria-hidden="true">*</span></label>
						<select id="appointment-reason" name="reason" required>
							<option value="">Select a reason</option>
							<option>General Advising</option>
							<option>Degree Planning</option>
							<option>Course Selection</option>
							<option>Academic Progress</option>
							<option>Other</option>
						</select>
					</div>
					<div class="student-advising-field">
						<label for="appointment-comments">Comments <span class="muted">(Optional)</span></label>
						<textarea id="appointment-comments" name="comments" maxlength="250" rows="3" placeholder="Briefly describe what you would like to discuss..."></textarea>
						<p class="student-advising-count"><span id="appointment-comment-count">0</span> / 250</p>
					</div>
					<div class="student-advising-actions">
						<button class="btn" id="schedule-appointment-submit" type="submit" disabled>Schedule Appointment</button>
						<button class="btn light" type="reset">Clear</button>
					</div>
				</form>
				<?php endif; ?>
			</div>
		</section>

		<section class="student-advising-panel" aria-labelledby="my-appointments-title">
			<h2 id="my-appointments-title">My Appointments</h2>
			<div class="student-advising-panel-body">
				<nav class="student-appt-filters" aria-label="Filter appointments">
					<?php foreach (['All', 'Upcoming', 'Past', 'Cancelled'] as $appointmentFilter): ?>
						<a class="student-appt-filter" href="advisor.php?status=<?= rawurlencode($appointmentFilter) ?>" <?= $filter === $appointmentFilter ? 'aria-current="page"' : '' ?>><?= e($appointmentFilter) ?><?= $appointmentFilter === 'Upcoming' ? ' (' . count(array_filter($appointments, static fn(array $appointment): bool => in_array($appointment['status'], ['Pending', 'Scheduled'], true) && new DateTimeImmutable((string)$appointment['requested_DateTime']) >= $now)) . ')' : '' ?></a>
					<?php endforeach; ?>
				</nav>
				<?php if (!$hasFilteredAppointments): ?>
					<div class="student-appt-empty" role="status">
						<h3 style="margin:0 0 5px;color:#17375e"><?= $appointments ? 'No ' . e(strtolower($filter)) . ' appointments' : 'No appointments yet' ?></h3>
						<p style="margin:0"><?= $appointments ? 'Choose another status filter to view your appointment history.' : 'Your advisor appointment requests and their status will appear here.' ?></p>
					</div>
				<?php else: ?>
					<div class="student-appt-table-wrap" role="region" aria-label="Your appointments" tabindex="0">
						<table class="student-appt-table">
							<thead><tr><th scope="col">Date &amp; Time</th><th scope="col">Advisor</th><th scope="col">Reason</th><th scope="col">Status</th></tr></thead>
							<tbody>
							<?php foreach ($filteredAppointments as $appointment): ?>
								<?php
									$status = (string)$appointment['status'];
									$statusClass = match ($status) {
										'Pending' => 'pending',
										'Scheduled' => 'scheduled',
										'Completed' => 'completed',
										'Cancelled' => 'cancelled',
										'Denied' => 'denied',
										default => 'pending',
									};
									$appointmentDate = new DateTimeImmutable((string)$appointment['requested_DateTime']);
									$reasonLabel = (string)($appointment['student_Reason'] ?? '—');
								?>
								<tr>
									<td data-label="Date &amp; Time"><div class="student-appt-date"><strong><?= e($appointmentDate->format('D, M j, Y')) ?></strong><span><?= e($appointmentDate->format('g:i A')) ?> – <?= e($appointmentDate->modify('+30 minutes')->format('g:i A')) ?></span></div></td>
									<td data-label="Advisor"><?= e(trim((string)$appointment['advisor_Name'])) ?></td>
									<td data-label="Reason"><div class="student-appt-reason"><?= nl2br(e($reasonLabel)) ?><?php if (!empty($appointment['advisor_Response'])): ?><div class="student-appt-response">Advisor: <?= e((string)$appointment['advisor_Response']) ?></div><?php endif; ?></div></td>
									<td data-label="Status"><span class="student-appt-status student-appt-status--<?= e($statusClass) ?>"><?= e($status) ?></span></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</div>
		</section>
	</div>
</main>

<script>
(() => {
	const dateInput = document.getElementById('appointment-date');
	const advisorSelect = document.getElementById('advisor-id');
	const timeSelect = document.getElementById('appointment-time');
	const timeHelp = document.getElementById('appointment-time-help');
	const comments = document.getElementById('appointment-comments');
	const count = document.getElementById('appointment-comment-count');
	if (!dateInput || !advisorSelect || !timeSelect) return;

	const form = timeSelect.form;
	const submitButton = document.getElementById('schedule-appointment-submit');
	const endpoint = <?= json_encode(url('student/advising_availability.php'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
	let requestVersion = 0;
	let verifiedSubmit = false;
	const resetTimes = (label, disabled = true) => {
		timeSelect.replaceChildren(new Option(label, ''));
		timeSelect.disabled = disabled;
		if (submitButton) submitButton.disabled = true;
	};
	const loadTimes = async () => {
		const version = ++requestVersion;
		const date = dateInput.value, advisorID = Number(advisorSelect.value);
		const previouslySelected = timeSelect.value;
		resetTimes(!date || !advisorID ? 'Select a date first' : 'Checking availability…', true);
		if (!date || !advisorID) {
			timeHelp.textContent = 'Choose a date to see times from your advisor’s published availability.';
			return [];
		}
		timeHelp.textContent = 'Loading the advisor’s current availability…';
		try {
			const url = new URL(endpoint, window.location.href);
			url.searchParams.set('advisor_ID', String(advisorID));
			url.searchParams.set('date', date);
			const response = await fetch(url, {
				credentials: 'same-origin',
				headers: { Accept: 'application/json' },
				cache: 'no-store',
			});
			const result = await response.json();
			if (version !== requestVersion) return [];
			if (!response.ok) throw new Error(result.message || 'Unable to load available times.');
			const slots = Array.isArray(result.available_times) ? result.available_times : [];
			if (!slots.length) {
				resetTimes('No available times', true);
				timeHelp.textContent = result.message || 'No open 30-minute times are available for this date.';
				return [];
			}
			resetTimes('Select an available time', false);
			slots.forEach((slot) => timeSelect.add(new Option(slot.label, slot.value)));
			if (previouslySelected && slots.some((slot) => slot.value === previouslySelected)) {
				timeSelect.value = previouslySelected;
			}
			timeHelp.textContent = `${slots.length} available time${slots.length === 1 ? '' : 's'} on ${result.day_name}.`;
			if (submitButton) submitButton.disabled = !timeSelect.value;
			return slots.map((slot) => slot.value);
		} catch (error) {
			if (version !== requestVersion) return [];
			resetTimes('Availability unavailable', true);
			timeHelp.textContent = error.message || 'Unable to load available times. Please try again.';
			return [];
		}
	};
	dateInput.addEventListener('change', () => { timeSelect.value = ''; loadTimes(); });
	advisorSelect.addEventListener('change', () => { timeSelect.value = ''; loadTimes(); });
	timeSelect.addEventListener('change', () => { if (submitButton) submitButton.disabled = !timeSelect.value; });
	window.setInterval(() => {
		if (dateInput.value && document.activeElement !== timeSelect) loadTimes();
	}, 60000);
	form?.addEventListener('submit', async (event) => {
		if (verifiedSubmit) { verifiedSubmit = false; return; }
		event.preventDefault();
		const selectedTime = timeSelect.value;
		const currentOptions = await loadTimes();
		if (!selectedTime || !currentOptions.includes(selectedTime)) {
			timeSelect.value = '';
			if (submitButton) submitButton.disabled = true;
			timeHelp.textContent = 'That time is no longer available. Select a current available time.';
			return;
		}
		verifiedSubmit = true;
		form.requestSubmit();
	});
	form?.addEventListener('reset', () => {
		window.setTimeout(() => {
			++requestVersion;
			resetTimes('Select a date first', true);
			timeHelp.textContent = 'Choose a date to see times from your advisor’s published availability.';
		}, 0);
	});
	if (comments && count) {
		const updateCount = () => { count.textContent = String(comments.value.length); };
		comments.addEventListener('input', updateCount);
		comments.form?.addEventListener('reset', () => window.setTimeout(updateCount, 0));
	}
})();
</script>
