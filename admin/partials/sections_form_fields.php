<?php
declare(strict_types=1);
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);

$createSemesterValue = (int) ($createSectionDraft['semester_id'] ?? $spring2027SemesterID);
if ($createSemesterValue !== $spring2027SemesterID) $createSemesterValue = $spring2027SemesterID;
?>
<fieldset class="section-form-group section-course-group">
  <legend><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/></svg>Course Information</legend>
  <div class="section-group-grid section-course-grid">
    <div class="section-field">
      <label for="semester_id">Semester</label>
      <select name="semester_id" id="semester_id" required>
        <?php foreach ($semesters as $semester): $lockedSemester = (int) $semester['semester_ID'] === $fall2026SemesterID; ?>
          <option value="<?= (int) $semester['semester_ID'] ?>" <?= $lockedSemester ? 'disabled' : '' ?> <?= $createSemesterValue === (int) $semester['semester_ID'] ? 'selected' : '' ?>><?= e((string) $semester['semester_Name']) ?><?= $lockedSemester ? ' — Locked' : '' ?></option>
        <?php endforeach; ?>
      </select>
      <small class="section-field-note" id="create-semester-lock-note">Fall 2026 is locked for section scheduling.</small>
    </div>
    <div class="section-field section-course-picker">
      <label for="course-search">Course</label>
      <input type="search" id="course-search" placeholder="Search by course ID or name…" autocomplete="off">
      <select name="course_id" id="course_id" required>
        <option value="">Select course</option>
        <?php foreach ($courses as $course): ?>
          <option value="<?= e((string) $course['course_ID']) ?>" data-dept="<?= (int) $course['dept_ID'] ?>" data-dept-name="<?= e((string) $course['dept_Name']) ?>" data-course-credits="<?= (int) $course['course_Credits'] ?>" <?= (string) ($createSectionDraft['course_id'] ?? '') === (string) $course['course_ID'] ? 'selected' : '' ?>><?= e((string) $course['course_ID']) ?> — <?= e((string) $course['course_Name']) ?></option>
        <?php endforeach; ?>
      </select>
      <div class="section-course-meta" aria-live="polite"><span>Department <strong id="create-course-department">Select a course</strong></span><span>Credits <strong id="create-course-credits">—</strong></span></div>
    </div>
    <div class="section-field section-number-field">
      <label for="section_no">Section number</label>
      <div class="section-auto-control"><select name="section_no" id="section_no" required disabled><option value="">Auto-assign section number</option><?php for ($number = 1; $number <= 999; $number++): ?><option value="<?= $number ?>" <?= (int) ($createSectionDraft['section_no'] ?? 0) === $number ? 'selected' : '' ?>><?= str_pad((string) $number, 3, '0', STR_PAD_LEFT) ?></option><?php endfor; ?></select><button type="button" class="btn light" id="auto-section-number">Auto</button></div>
      <small id="create-section-availability" class="section-field-note" role="status" aria-live="polite">Choose a course to find the next available section number.</small>
    </div>
    <div class="section-field">
      <label for="manual_crn">CRN (optional manual override)</label>
      <input type="text" id="manual_crn" name="manual_crn" inputmode="numeric" autocomplete="off" maxlength="5" pattern="[0-9]{5}" placeholder="Auto-generated if blank" value="<?= e((string) ($createSectionDraft['manual_crn'] ?? '')) ?>" aria-describedby="manual-crn-help<?= $action === 'create' && $error !== '' && str_contains(strtolower($error), 'crn') ? ' manual-crn-error' : '' ?>">
      <small id="manual-crn-help" class="section-field-note">Enter exactly five digits. Existing six-digit CRNs are unchanged.</small>
      <?php if ($action === 'create' && $error !== '' && str_contains(strtolower($error), 'crn')): ?><small id="manual-crn-error" class="section-field-note" role="alert"><?= e($error) ?></small><?php endif; ?>
    </div>
  </div>
</fieldset>

<fieldset class="section-form-group section-schedule-group">
  <legend><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>Schedule</legend>
  <div class="section-group-grid section-schedule-grid">
    <div class="section-field section-day-field">
      <label>Meeting days</label>
      <input type="hidden" name="meeting_days" id="meeting_days" value="<?= e((string) ($createSectionDraft['meeting_days'] ?? '')) ?>">
      <div class="section-day-options" role="group" aria-label="Meeting days">
        <button type="button" data-meeting-day="mw" aria-pressed="<?= ($createSectionDraft['meeting_days'] ?? '') === 'mw' ? 'true' : 'false' ?>" disabled>Monday / Wednesday</button>
        <button type="button" data-meeting-day="tth" aria-pressed="<?= ($createSectionDraft['meeting_days'] ?? '') === 'tth' ? 'true' : 'false' ?>" disabled>Tuesday / Thursday</button>
        <button type="button" data-meeting-day="fri" aria-pressed="<?= ($createSectionDraft['meeting_days'] ?? '') === 'fri' ? 'true' : 'false' ?>" disabled>Friday</button>
      </div>
      <small class="section-field-note">Choose the meeting pattern before selecting a time.</small>
    </div>
    <div class="section-field">
      <label for="time_slot_id">Time slot</label>
      <select name="time_slot_id" id="time_slot_id" required disabled><option value="">Select meeting days first</option></select>
      <small class="section-field-note" id="create-schedule-availability" role="status" aria-live="polite">Available patterns are matched to course requirements and eligible instructors.</small>
    </div>
  </div>
</fieldset>

<fieldset class="section-form-group">
  <legend><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>Instructor Assignment</legend>
  <div class="section-group-grid section-instructor-grid">
    <div class="section-field">
      <label for="faculty_id">Available instructor</label>
      <select name="faculty_id" id="faculty_id" required disabled><option value="">Select course, days, and time</option></select>
      <small class="section-field-note" id="create-instructor-filter-message" role="status" aria-live="polite">Choose course, meeting days, and time to see eligible instructors.</small>
    </div>
    <?php require __DIR__ . '/faculty_workload_preview.php'; ?>
  </div>
</fieldset>

<fieldset class="section-form-group">
  <legend><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21h18M5 21V8l7-5 7 5v13M9 21v-7h6v7M8 10h.01M16 10h.01"/></svg>Location &amp; Capacity</legend>
  <div class="section-group-grid section-location-grid">
    <div class="section-field"><label for="room_type">Room type</label><select name="room_type" id="room_type" disabled><option value="lecture" <?= ($createSectionDraft['room_type'] ?? 'lecture') === 'lecture' ? 'selected' : '' ?>>Lecture Room</option><option value="lab" <?= ($createSectionDraft['room_type'] ?? '') === 'lab' ? 'selected' : '' ?>>Laboratory</option></select></div>
    <div class="section-field"><label for="room_id">Available classroom</label><select name="room_id" id="room_id" required disabled><option value="">Select instructor first</option><?php foreach ($lectureRooms as $room): ?><option value="<?= (int) $room['lecture_ID'] ?>" data-capacity="<?= (int) $room['avail_Seats'] ?>" data-room-type="lecture" <?= (int) ($createSectionDraft['room_id'] ?? 0) === (int) $room['lecture_ID'] ? 'selected' : '' ?>><?= e((string) $room['Bldg_Name']) ?> <?= e((string) $room['room_Number']) ?></option><?php endforeach; ?><?php foreach ($labRooms as $room): ?><option value="<?= (int) $room['lab_ID'] ?>" data-capacity="<?= (int) $room['no_Of_Workstations'] ?>" data-room-type="lab" <?= (int) ($createSectionDraft['room_id'] ?? 0) === (int) $room['lab_ID'] ? 'selected' : '' ?>><?= e((string) $room['Bldg_Name']) ?> <?= e((string) $room['room_Number']) ?></option><?php endforeach; ?></select><small class="section-field-note" id="create-room-availability" role="status" aria-live="polite">Choose an instructor to see available rooms.</small></div>
    <div class="section-capacity-summary" aria-live="polite">
      <span><small>Total capacity</small><strong id="create-capacity-total">—</strong></span><span><small>Enrolled</small><strong id="create-enrolled-count">0</strong></span><span><small>Available seats</small><strong id="create-seats-available">—</strong></span>
      <small id="create-enrollment-validation" class="section-capacity-note">Choose an available room to display capacity.</small>
    </div>
  </div>
</fieldset>
