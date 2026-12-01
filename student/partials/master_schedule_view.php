<?php declare(strict_types=1); ?>
<?php
$columns=['crn'=>'CRN','course_id'=>'Course ID','credits'=>'Credits','course_name'=>'Course Name','section'=>'Section ID','instructor'=>'Instructor','room'=>'Room','days'=>'Days','time'=>'Meeting Time','department'=>'Department','minimum'=>'Minimum Enrollment','available'=>'Available Seats','capacity'=>'Seat Capacity','enrolled'=>'Actual Enrollment','mode'=>'Mode','status'=>'Schedule Status','enrollment_status'=>'Enrollment Status'];
$sortUrl=static function(string $key) use($sort,$direction):string{$q=$_GET;$q['sort']=$key;$q['direction']=($sort===$key&&$direction==='asc')?'desc':'asc';$q['page']=1;return 'master-schedule.php?'.http_build_query($q);};
$exportQuery=$_GET;$exportQuery['export']='csv';
?>
<style>
.st-ms{--navy:#102c54;--blue:#0d4e91;--line:#c9d8ea;color:#142a4b;min-width:0}.st-ms *{box-sizing:border-box}.st-ms-card{margin:0 0 14px;border:1px solid var(--line);border-radius:13px;background:#fff;box-shadow:0 2px 6px #102c540f;overflow:hidden}.st-ms-toolbar{display:grid;grid-template-columns:minmax(220px,2fr) minmax(145px,1fr) minmax(145px,1fr) minmax(135px,1fr) auto;gap:10px;align-items:end;padding:12px}.st-ms-field{min-width:0}.st-ms-field label{display:block;margin:0 0 4px;font-size:12px;font-weight:700;color:#152f55}.st-ms-field input,.st-ms-field select{width:100%;min-width:0;height:38px;padding:6px 9px;border:1px solid #b7c9df;border-radius:7px;background:#fff;color:#142b4d;font:inherit;font-size:13px}.st-ms-actions{display:flex;gap:7px}.st-ms-btn{display:inline-flex;min-height:38px;align-items:center;justify-content:center;padding:7px 12px;border:1px solid var(--blue);border-radius:7px;background:var(--blue);color:#fff;text-decoration:none;font-size:13px;font-weight:700;white-space:nowrap;cursor:pointer}.st-ms-btn.light{background:#fff;border-color:#b7c9df;color:#174875}.st-ms-heading{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:10px 13px;border-bottom:1px solid #d9e4f1;background:#f1f6fc}.st-ms-heading h2{margin:0;color:var(--navy);font-size:17px}.st-ms-count{padding:4px 9px;border:1px solid #a9c6e7;border-radius:99px;background:#edf5ff;font-size:12px;font-weight:700}.st-ms-scroll{max-width:100%;overflow:auto;max-height:70vh}.st-ms-table{width:100%;min-width:1450px;table-layout:fixed;border-collapse:collapse;font-size:12px}.st-ms-table th,.st-ms-table td{padding:7px 8px;border-bottom:1px solid #e0e7f0;text-align:left;vertical-align:middle;line-height:1.25}.st-ms-table th{position:sticky;top:0;z-index:1;background:#e6eef8;color:#112c52;font-size:11px}.st-ms-table th a{color:inherit;text-decoration:none}.st-ms-table th a:hover{text-decoration:underline}.st-ms-table tbody tr:nth-child(even){background:#f7f9fc}.st-ms-table tbody tr:hover{background:#edf4fc}.st-ms-table td.num{text-align:center;font-variant-numeric:tabular-nums}.st-ms-table td.nowrap{white-space:nowrap}.st-ms-table .truncate{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.st-ms-table .code{padding:0;border:0;background:none;color:#174f8f;font:inherit;font-weight:700;text-decoration:underline;cursor:pointer}.st-ms-table .crn{font-weight:700;white-space:nowrap}.st-ms-badge{display:inline-block;padding:2px 7px;border:1px solid #adc4e0;border-radius:999px;background:#f4f8fd;color:#24466f;font-size:10px;font-weight:700;white-space:nowrap}.st-ms-badge.scheduled,.st-ms-badge.open{border-color:#9bc7aa;background:#eef8f0;color:#1c6838}.st-ms-badge.attention,.st-ms-badge.below-minimum,.st-ms-badge.full{border-color:#e3b5a7;background:#fff2ed;color:#9a3923}.st-ms-badge.canceled,.st-ms-badge.empty{border-color:#cad5e3;background:#f2f5f9;color:#596b82}.st-ms-empty{text-align:center!important;padding:28px!important;color:#526985}.st-ms-footer{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:10px 13px;color:#526985;font-size:12px}.st-ms-pager{display:flex;gap:6px}.st-ms-pager a{padding:6px 10px;border:1px solid #b7c9df;border-radius:6px;color:#174875;text-decoration:none}.st-ms-table .c-crn{width:83px}.st-ms-table .c-id{width:83px}.st-ms-table .c-credits{width:53px}.st-ms-table .c-name{width:160px}.st-ms-table .c-section{width:62px}.st-ms-table .c-instructor{width:125px}.st-ms-table .c-room{width:90px}.st-ms-table .c-days{width:86px}.st-ms-table .c-time{width:122px}.st-ms-table .c-dept{width:120px}.st-ms-table .c-min,.st-ms-table .c-avail,.st-ms-table .c-cap,.st-ms-table .c-enrolled{width:80px}.st-ms-table .c-mode{width:82px}.st-ms-table .c-status{width:94px}.st-ms-table .c-enroll-status{width:110px}@media(max-width:1000px){.st-ms-toolbar{grid-template-columns:repeat(2,minmax(0,1fr))}.st-ms-actions{grid-column:1/-1}}@media(max-width:520px){.st-ms-toolbar{grid-template-columns:1fr}.st-ms-actions{grid-column:auto}.st-ms-actions .st-ms-btn{flex:1;min-height:43px}.st-ms-heading,.st-ms-footer{align-items:flex-start;flex-direction:column}}
</style>
<div class="st-ms">
  <section class="st-ms-card" aria-label="Master Schedule filters"><form class="st-ms-toolbar" method="get" action="master-schedule.php" role="search">
    <div class="st-ms-field"><label for="course">Course, instructor, or CRN</label><input id="course" name="q" type="search" value="<?= e($filterCourse) ?>" placeholder="Search course, instructor, or CRN"></div>
    <div class="st-ms-field"><label for="semester">Semester</label><select id="semester" name="semester"><?php foreach($semesters as $term): ?><option value="<?= (int)$term['semester_ID'] ?>" <?= $semesterID===(int)$term['semester_ID']?'selected':'' ?>><?= e($term['semester_Name']) ?></option><?php endforeach; ?></select></div>
    <div class="st-ms-field"><label for="dept">Department</label><select id="dept" name="dept"><option value="">All departments</option><?php foreach($departments as $dept): ?><option value="<?= (int)$dept['dept_ID'] ?>" <?= $filterDepartment===(int)$dept['dept_ID']?'selected':'' ?>><?= e($dept['dept_Name']) ?></option><?php endforeach; ?></select></div>
    <div class="st-ms-field"><label for="day">Meeting day</label><select id="day" name="day"><option value="">Any day</option><?php foreach(['Monday','Tuesday','Wednesday','Thursday','Friday'] as $day): ?><option value="<?= e($day) ?>" <?= $filterDay===$day?'selected':'' ?>><?= e($day) ?></option><?php endforeach; ?></select></div>
    <div class="st-ms-field"><label for="seats">Enrollment status</label><select id="seats" name="seats"><option value="">All statuses</option><?php foreach(['Empty','Below Minimum','Open','Full','Canceled'] as $seatOption): ?><option value="<?= e($seatOption) ?>" <?= $filterSeats===$seatOption?'selected':'' ?>><?= e($seatOption) ?></option><?php endforeach; ?></select></div>
    <div class="st-ms-actions"><button class="st-ms-btn" type="submit">Search</button><a class="st-ms-btn light" href="master-schedule.php">Reset</a><a class="st-ms-btn light" href="master-schedule.php?<?= e(http_build_query($exportQuery)) ?>">Export CSV</a></div>
  </form></section>
  <section class="st-ms-card" aria-labelledby="st-ms-title"><header class="st-ms-heading"><h2 id="st-ms-title">Course Sections · <?= e($semesterName) ?></h2><span class="st-ms-count"><?= number_format($totalSections) ?> sections</span></header>
  <div class="st-ms-scroll" role="region" aria-label="Master Schedule results; scroll horizontally to view all columns" tabindex="0"><table class="st-ms-table"><caption class="visually-hidden">Course sections, instructors, rooms, times, enrollment, and status</caption><thead><tr><?php foreach($columns as $key=>$label): $colClass=match($key){'crn'=>'crn','course_id'=>'id','credits'=>'credits','course_name'=>'name','section'=>'section','instructor'=>'instructor','room'=>'room','days'=>'days','time'=>'time','department'=>'dept','minimum'=>'min','available'=>'avail','capacity'=>'cap','enrolled'=>'enrolled','mode'=>'mode','status'=>'status',default=>'enroll-status'};$arrow=$sort===$key?($direction==='asc'?'↑':'↓'):'↕'; ?><th class="c-<?= e($colClass) ?>" scope="col"><a href="<?= e($sortUrl($key)) ?>"><?= e($label) ?> <span aria-hidden="true"><?= $arrow ?></span></a></th><?php endforeach; ?></tr></thead><tbody>
  <?php if(!$sections): ?><tr><td class="st-ms-empty" colspan="17">No sections match the selected filters.</td></tr><?php else: foreach($sections as $section): $meeting=format_time_range($section['start_Time']??null,$section['end_Time']??null);$statusClass=strtolower(str_replace(' ','-',(string)$section['schedule_Status']));$enrollmentClass=strtolower(str_replace(' ','-',(string)$section['enrollment_Status'])); ?>
  <tr><td class="crn c-crn"><a href="course-details.php?crn=<?= (int)$section['CRN'] ?>"><?= e((string)$section['CRN']) ?></a></td><td class="c-id nowrap"><button type="button" class="code ash-course-trigger" data-course-id="<?= e((string)$section['course_ID']) ?>" aria-haspopup="dialog" title="View course details and prerequisites"><?= e((string)$section['course_ID']) ?></button></td><td class="num c-credits"><?= e((string)$section['course_Credits']) ?></td><td class="c-name"><div class="truncate" title="<?= e((string)$section['course_Name']) ?>"><?= e((string)$section['course_Name']) ?></div></td><td class="num nowrap c-section"><?= e(str_pad((string)$section['section_No'],2,'0',STR_PAD_LEFT)) ?></td><td class="c-instructor"><div class="truncate" title="<?= e((string)$section['faculty_Name']) ?>"><?= e((string)$section['faculty_Name']) ?></div></td><td class="c-room"><div class="truncate" title="<?= e((string)($section['room_Label']??'Unassigned')) ?>"><?= e((string)($section['room_Label']??'Unassigned')) ?></div></td><td class="nowrap c-days"><?= e(implode(', ',array_map(static fn($d)=>substr((string)$d,0,3),$section['days']??[]))) ?></td><td class="nowrap c-time"><?= e($meeting) ?></td><td class="c-dept"><div class="truncate" title="<?= e((string)$section['dept_Name']) ?>"><?= e((string)$section['dept_Name']) ?></div></td><td class="num c-min">5</td><td class="num c-avail"><?= (int)$section['remaining_Seats'] ?></td><td class="num c-cap"><?= (int)$section['maximum_enrollment'] ?></td><td class="num c-enrolled"><?= (int)$section['enrolled'] ?></td><td class="c-mode"><?= e((string)$section['instruction_Mode']) ?></td><td class="c-status"><span class="st-ms-badge <?= e($statusClass) ?>"><?= e((string)$section['schedule_Status']) ?></span></td><td class="c-enroll-status"><span class="st-ms-badge <?= e($enrollmentClass) ?>"><?= e((string)$section['enrollment_Status']) ?></span></td></tr>
  <?php endforeach; endif; ?></tbody></table></div>
  <footer class="st-ms-footer"><span>Showing <?= $totalSections ? (($pageNumber-1)*$perPage+1) : 0 ?>–<?= min($pageNumber*$perPage,$totalSections) ?> of <?= (int)$totalSections ?> sections</span><span>Page <?= (int)$pageNumber ?> of <?= (int)$totalPages ?></span><?php if($totalPages>1): ?><nav class="st-ms-pager" aria-label="Master Schedule pages"><?php if($pageNumber>1): ?><a href="<?= e($pageUrl($pageNumber-1)) ?>">Previous</a><?php endif; ?><?php if($pageNumber<$totalPages): ?><a href="<?= e($pageUrl($pageNumber+1)) ?>">Next</a><?php endif; ?></nav><?php endif; ?></footer>
  </section>
</div>

<!-- ashford-prereq-popup-v1 -->
<style>
.ash-ms .ash-course-trigger{border:0;background:none;padding:0;cursor:pointer;text-decoration:underline;text-underline-offset:3px;font:inherit}
.ash-ms .ash-course-trigger:focus-visible{outline:2px solid #284eb0;outline-offset:3px}
.ash-course-dialog{border:0;border-radius:14px;padding:0;width:min(92vw,650px);max-height:85vh;box-shadow:0 18px 55px #0f172a55;color:#172554}
.ash-course-dialog::backdrop{background:#0f172a99}
.ash-course-dialog .ash-dialog-body{padding:24px;overflow:auto;max-height:80vh}
.ash-course-dialog .ash-dialog-top{display:flex;justify-content:space-between;gap:12px;align-items:start}
.ash-course-dialog .ash-dialog-close{background:#e2e8f0;border:0;border-radius:7px;padding:7px 12px;cursor:pointer}
.ash-course-dialog .ash-prereq-list{padding-left:25px}
.ash-course-dialog .ash-prereq-list li{margin:12px 0}
.ash-course-dialog .ash-muted{color:#64748b;font-size:13px}
</style>
<dialog id="ash-course-dialog" class="ash-course-dialog" aria-labelledby="ash-dialog-title">
  <div class="ash-dialog-body">
    <div class="ash-dialog-top">
      <div><h2 id="ash-dialog-title">Course information</h2><p id="ash-dialog-meta" class="ash-muted"></p></div>
      <button type="button" id="ash-dialog-close" class="ash-dialog-close" aria-label="Close course details">Close</button>
    </div>
    <p id="ash-dialog-description"></p>
    <h3 id="ash-dialog-prereq-title">Prerequisites</h3>
    <div id="ash-dialog-prereqs"></div>
  </div>
</dialog>
<script type="application/json" id="ash-course-details-json"><?= json_encode($courseDetails, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<script>
(function () {
  'use strict';
  const dialog = document.getElementById('ash-course-dialog');
  const data = JSON.parse(document.getElementById('ash-course-details-json').textContent || '{}');
  const title = document.getElementById('ash-dialog-title');
  const meta = document.getElementById('ash-dialog-meta');
  const desc = document.getElementById('ash-dialog-description');
  const heading = document.getElementById('ash-dialog-prereq-title');
  const content = document.getElementById('ash-dialog-prereqs');
  const close = document.getElementById('ash-dialog-close');
  let previousFocus = null;
  function openCourse(id) {
    const course = data[id];
    if (!course) return;
    previousFocus = document.activeElement;
    title.textContent = course.course_ID + ' — ' + course.course_Name;
    meta.textContent = course.course_Type + ' · ' + course.course_Credits + ' credits';
    desc.textContent = course.course_DSC || 'No description available.';
    const requirements = course.prerequisites || [];
    heading.textContent = 'Prerequisites (' + requirements.length + ')';
    content.replaceChildren();
    if (!requirements.length) {
      const p = document.createElement('p');
      p.textContent = 'No prerequisites required.';
      content.append(p);
    } else {
      const ol = document.createElement('ol');
      ol.className = 'ash-prereq-list';
      requirements.forEach(function (req) {
        const li = document.createElement('li');
        const strong = document.createElement('strong');
        strong.textContent = req.prerequisite_course_ID + ' — ' + req.prerequisite_Name;
        const info = document.createElement('div');
        info.className = 'ash-muted';
        info.textContent = req.prerequisite_Type + ' · Minimum grade: ' + req.min_Grade_Req + ' or higher';
        li.append(strong, info);
        ol.append(li);
      });
      content.append(ol);
    }
    dialog.showModal();
    close.focus();
  }
  document.addEventListener('click', function (event) {
    const trigger = event.target.closest('.ash-course-trigger');
    if (trigger) openCourse(trigger.dataset.courseId);
  });
  close.addEventListener('click', function () { dialog.close(); });
  dialog.addEventListener('close', function () { if (previousFocus) previousFocus.focus(); });
  dialog.addEventListener('click', function (event) { if (event.target === dialog) dialog.close(); });
})();
</script>
