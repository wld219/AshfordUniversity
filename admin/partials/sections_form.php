<?php
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);

$sectionListQuery = http_build_query(['semester' => $filterSemester, 'dept' => $filterDept, 'search' => $search]);
?>
<section class="sections-create-card" aria-labelledby="sections-create-title">
  <div class="sections-create-heading"><h2 id="sections-create-title">Create Section</h2><span>New sections are scheduled in Spring 2027.</span></div>
  <form method="post" action="sections.php?<?= e($sectionListQuery) ?>#sections-panel-create" id="ashford-create-section-form" class="form-grid section-create-form" data-workload-preview>
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <?php require __DIR__ . '/sections_form_fields.php'; ?>
    <div class="section-create-actions"><button type="submit" class="btn" disabled>Create Section</button><button type="reset" class="btn light">Reset</button></div>
  </form>
</section>
<?php
$ashfordTaken = all_rows($pdo, 'SELECT course_ID, semester_ID, section_No FROM Course_Section WHERE semester_ID = ?', [$spring2027SemesterID]);
$ashfordAssignments = all_rows($pdo, 'SELECT semester_ID, time_Slot_ID, faculty_ID, lecture_ID, lab_ID FROM Course_Section WHERE semester_ID = ? AND is_Cancelled = 0', [$spring2027SemesterID]);
$ashfordDepartments = $pdo->query('SELECT course_ID, dept_ID FROM Course')->fetchAll(PDO::FETCH_ASSOC);
$ashfordFacultyDepts = $pdo->query('SELECT faculty_ID, dept_ID FROM Faculty_Department')->fetchAll(PDO::FETCH_ASSOC);
$ashfordSlotDays = $pdo->query('SELECT tsd.time_Slot_ID, tsd.day_ID, d.day_Of_Week FROM Time_Slot_Day tsd JOIN Day d ON d.day_ID = tsd.day_ID')->fetchAll(PDO::FETCH_ASSOC);
$ashfordSlotPeriods = $pdo->query('SELECT tsp.time_Slot_ID, p.start_Time, p.end_Time FROM Time_Slot_Period tsp JOIN Period p ON p.period_ID = tsp.period_ID')->fetchAll(PDO::FETCH_ASSOC);
$ashfordSlotLabels = [];
foreach ($timeSlots as $slotRow) $ashfordSlotLabels[(int) $slotRow['time_Slot_ID']] = time_slot_label($pdo, (int) $slotRow['time_Slot_ID']);
?>
<script>
(function(){
 const form=document.getElementById('ashford-create-section-form');if(!form)return;
 const data=<?= json_encode(['taken'=>$ashfordTaken,'assignments'=>$ashfordAssignments,'departments'=>$ashfordDepartments,'facultyDepts'=>$ashfordFacultyDepts,'days'=>$ashfordSlotDays,'periods'=>$ashfordSlotPeriods,'slots'=>$ashfordSlotLabels,'workloads'=>$facultyWorkloadLabels,'faculty'=>array_map(static fn(array $row): array => ['faculty_ID'=>(int) $row['faculty_ID'],'name'=>(string) $row['name'],'faculty_Type'=>(string) $row['faculty_Type']], $faculty)],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
 const get=name=>form.elements.namedItem(name),semester=get('semester_id'),course=get('course_id'),section=get('section_no'),faculty=get('faculty_id'),slot=get('time_slot_id'),roomType=get('room_type'),room=get('room_id'),meetingDays=get('meeting_days'),courseSearch=document.getElementById('course-search');
 const sectionMsg=document.getElementById('create-section-availability'),capacityMsg=document.getElementById('create-enrollment-validation'),submit=form.querySelector('button[type="submit"]'),dayButtons=[...form.querySelectorAll('[data-meeting-day]')],choices=select=>Array.from(select.options).filter(option=>option.value),eq=(a,b)=>String(a)===String(b);
 [course,section,faculty,room].forEach(select=>choices(select).forEach(option=>option.dataset.label=option.textContent.trim()));
 const facultySource=data.faculty.map(member=>({value:String(member.faculty_ID),name:member.name,type:member.faculty_Type}));
 const roomSource=choices(room).map(option=>({value:option.value,label:option.dataset.label,capacity:option.dataset.capacity,type:option.dataset.roomType}));
 const deptOf=id=>data.departments.find(item=>eq(item.course_ID,id))?.dept_ID;
 const facultyInDept=(id,dept)=>data.facultyDepts.some(item=>eq(item.faculty_ID,id)&&eq(item.dept_ID,dept));
 const overlaps=(a,b)=>{if(!a||!b)return false;const days=data.days.filter(item=>eq(item.time_Slot_ID,a)).map(item=>String(item.day_ID));if(!data.days.some(item=>eq(item.time_Slot_ID,b)&&days.includes(String(item.day_ID))))return false;const pa=data.periods.filter(item=>eq(item.time_Slot_ID,a)),pb=data.periods.filter(item=>eq(item.time_Slot_ID,b));return pa.some(x=>pb.some(y=>x.start_Time<y.end_Time&&y.start_Time<x.end_Time));};
 const assignments=()=>data.assignments.filter(item=>eq(item.semester_ID,semester.value));
 const minute=value=>{const p=String(value||'').split(':').map(Number);return (p[0]||0)*60+(p[1]||0);};
 const dayGroup=days=>days.includes('Saturday')?'sat':days.includes('Friday')?'fri':days.includes('Monday')&&days.includes('Wednesday')?'mw':days.includes('Tuesday')&&days.includes('Thursday')?'tth':null;
 const selectedGroup=()=>dayButtons.find(button=>button.getAttribute('aria-pressed')==='true')?.dataset.meetingDay||'';
 const slotDays=id=>data.days.filter(item=>eq(item.time_Slot_ID,id)).map(item=>item.day_Of_Week);
 const slotDuration=id=>{const periods=data.periods.filter(item=>eq(item.time_Slot_ID,id));if(!periods.length)return 0;const start=Math.min(...periods.map(p=>minute(p.start_Time))),end=Math.max(...periods.map(p=>minute(p.end_Time)));return end-start;};
 const slotCompatible=option=>{const days=slotDays(option.value),group=dayGroup(days),chosen=selectedGroup();return chosen&&group===chosen&&!days.includes('Saturday');};
 const eligibleFaculty=option=>{const dept=deptOf(course.value);return !!(course.value&&facultyInDept(option.value,dept)&&!assignments().some(row=>eq(row.faculty_ID,option.value)&&overlaps(row.time_Slot_ID,slot.value)));};
 function setOptionState(option,reason='',hide=false){option.disabled=!!reason;option.hidden=!!hide;option.textContent=option.dataset.label+(reason?' — '+reason:'');}
 function pickAutomaticSection(){if(!course.value||!semester.value){section.value='';return;}section.value=choices(section).find(option=>!data.taken.some(row=>eq(row.semester_ID,semester.value)&&eq(row.course_ID,course.value)&&eq(row.section_No,option.value)))?.value||'';}
 function refresh(){
  const hasCourse=!!(semester.value&&course.value), selectedCourse=course.selectedOptions[0], dept=deptOf(course.value), credits=Number(selectedCourse?.dataset.courseCredits||0);section.disabled=!hasCourse;
  document.getElementById('create-course-department').textContent=hasCourse?(selectedCourse.dataset.deptName||'—'):'Select a course';document.getElementById('create-course-credits').textContent=hasCourse?credits+' credits':'—';
  choices(course).forEach(option=>{const query=courseSearch.value.trim().toLowerCase();setOptionState(option,!semester.value?'Select semester first':'',!!(query&&!option.dataset.label.toLowerCase().includes(query)));});
  choices(section).forEach(option=>setOptionState(option,!hasCourse?'Select course first':data.taken.some(row=>eq(row.semester_ID,semester.value)&&eq(row.course_ID,course.value)&&eq(row.section_No,option.value))?'Already assigned':''));if(section.selectedOptions[0]?.disabled)section.value='';
  sectionMsg.textContent=!hasCourse?'Choose a course to find the next available section number.':choices(section).some(option=>!option.disabled)?'Choose a number or use Auto to select the first available.':'No section numbers are available for this course and semester.';
  const hasDay=!!selectedGroup();dayButtons.forEach(button=>button.disabled=!hasCourse);
  slot.disabled=!(hasCourse&&hasDay);const previousSlot=slot.value;slot.replaceChildren(new Option(hasDay?'Select available time':'Select meeting days first',''));
  let compatibleSlots=hasCourse&&hasDay?choicesFromData():[];
  compatibleSlots=compatibleSlots.filter(item=>slotCompatible(item)&&!(selectedGroup()==='fri'&&credits===4&&slotDuration(item.time_Slot_ID)!==200));
  compatibleSlots.sort((a,b)=>{const pa=data.periods.filter(p=>eq(p.time_Slot_ID,a.time_Slot_ID)),pb=data.periods.filter(p=>eq(p.time_Slot_ID,b.time_Slot_ID));return Math.min(...pa.map(p=>minute(p.start_Time)))-Math.min(...pb.map(p=>minute(p.start_Time)));});
  for(const item of compatibleSlots){const count=facultySource.filter(member=>eligibleForSlot(member,item.time_Slot_ID)).length;if(!count)continue;const opt=new Option(data.slots[item.time_Slot_ID]+' · '+count+' instructor'+(count===1?'':'s'),String(item.time_Slot_ID));opt.dataset.label=opt.textContent;slot.add(opt);}
  if(previousSlot&&choices(slot).some(option=>option.value===previousSlot))slot.value=previousSlot;else slot.value='';
  const scheduleMessage=document.getElementById('create-schedule-availability');scheduleMessage.textContent=!hasCourse?'Choose a course first.':!hasDay?'Select meeting days to see compatible time slots.':choices(slot).length?'Time slots are filtered by course requirements and current instructor availability.':'No matching time slots have eligible instructors.';
  faculty.disabled=!slot.value;const previousFaculty=faculty.value;faculty.replaceChildren(new Option(slot.value?'Select available instructor':'Select course, days, and time',''));
  let candidates=slot.value?choicesFromFaculty():[];candidates=candidates.filter(option=>eligibleFaculty(option));candidates.sort((a,b)=>a.dataset.facultyName.localeCompare(b.dataset.facultyName));
  candidates.forEach(option=>{const load=data.workloads?.[option.value]?.[semester.value]||null;const calculatedType=load?.employment_type||'Unknown';const creditsLabel=load?.teaching_credits===null||load?.teaching_credits===undefined?'credits unknown':load.teaching_credits+' credits';const label=option.dataset.facultyName+' — '+calculatedType+' · '+creditsLabel;const copy=new Option(label,option.value);copy.dataset.label=label;copy.dataset.facultyName=option.dataset.facultyName;copy.dataset.recordedType=option.dataset.recordedType;faculty.add(copy);});
  if(previousFaculty&&choices(faculty).some(option=>option.value===previousFaculty))faculty.value=previousFaculty;
  const instructorNote=document.getElementById('create-instructor-filter-message');instructorNote.textContent=!slot.value?'Choose a course, meeting days, and available time first.':choices(faculty).length?choices(faculty).length+' eligible instructor'+(choices(faculty).length===1?'':'s')+' available.':'No eligible instructors are available for this meeting time.';
  roomType.disabled=!faculty.value;room.disabled=!(faculty.value&&slot.value);const priorRoom=room.value;room.replaceChildren(new Option(faculty.value?'Select available classroom':'Select instructor first',''));
  const roomOptions=(faculty.value?choicesFromRoom():[]).filter(option=>option.dataset.roomType===roomType.value&&!assignments().some(row=>eq(roomType.value==='lecture'?row.lecture_ID:row.lab_ID,option.value)&&overlaps(row.time_Slot_ID,slot.value)));
  roomOptions.forEach(option=>{const copy=new Option(option.dataset.label,option.value);copy.dataset.label=option.dataset.label;copy.dataset.capacity=option.dataset.capacity;copy.dataset.roomType=option.dataset.roomType;room.add(copy);});
  if(priorRoom&&choices(room).some(option=>option.value===priorRoom))room.value=priorRoom;
  const roomCount=choices(room).length;const roomMessage=document.getElementById('create-room-availability');roomMessage.textContent=!faculty.value?'Choose an instructor to see available rooms.':roomCount?roomCount+' available '+(roomType.value==='lab'?'laboratory/laboratories':'classroom(s)')+'.':'No compatible classrooms are available for this meeting time.';
  if(faculty.value&&!roomCount)capacityMsg.textContent='No compatible classrooms are available for this meeting time.';
  const roomCapacity=Number(room.selectedOptions[0]?.dataset.capacity||0),capacity=Math.min(10,roomCapacity);document.getElementById('create-capacity-total').textContent=room.value?String(capacity):'—';document.getElementById('create-enrolled-count').textContent='0';document.getElementById('create-seats-available').textContent=room.value?String(capacity):'—';if(room.value)capacityMsg.textContent=roomCapacity>10?'Section capacity is capped at 10 students (room capacity '+roomCapacity+').':'Section capacity is limited by room capacity.';else if(faculty.value&&roomCount)capacityMsg.textContent='Choose an available room to display capacity.';
  submit.disabled=!(semester.value&&course.value&&section.value&&selectedGroup()&&slot.value&&faculty.value&&roomType.value&&room.value);
 }
 function eligibleForSlot(member,timeSlotID){const dept=deptOf(course.value);return !!(course.value&&facultyInDept(member.value,dept)&&!assignments().some(row=>eq(row.faculty_ID,member.value)&&overlaps(row.time_Slot_ID,timeSlotID)));}
 function choicesFromData(){return data.days.reduce((rows,item)=>{if(!rows.some(row=>eq(row.time_Slot_ID,item.time_Slot_ID)))rows.push({time_Slot_ID:item.time_Slot_ID,value:String(item.time_Slot_ID)});return rows;},[]).filter(item=>data.slots[item.time_Slot_ID]);}
 function choicesFromFaculty(){return facultySource.map(member=>{const option=new Option(member.name,member.value);option.dataset.label=member.name;option.dataset.facultyName=member.name;option.dataset.recordedType=member.type;return option;});}
 function choicesFromRoom(){return roomSource.map(member=>{const option=new Option(member.label,member.value);option.dataset.label=member.label;option.dataset.capacity=member.capacity;option.dataset.roomType=member.type;return option;});}
 const resetDownstream=()=>{slot.value='';faculty.value='';room.value='';};
 semester.addEventListener('change',()=>{resetDownstream();refresh();pickAutomaticSection();refresh();});course.addEventListener('change',()=>{resetDownstream();dayButtons.forEach(button=>button.setAttribute('aria-pressed','false'));meetingDays.value='';section.value='';refresh();pickAutomaticSection();refresh();});
 dayButtons.forEach(button=>button.addEventListener('click',()=>{dayButtons.forEach(other=>other.setAttribute('aria-pressed',String(other===button)));meetingDays.value=button.dataset.meetingDay;resetDownstream();refresh();}));
 slot.addEventListener('change',()=>{faculty.value='';room.value='';refresh();});faculty.addEventListener('change',()=>{room.value='';refresh();});roomType.addEventListener('change',()=>{room.value='';refresh();});room.addEventListener('change',refresh);section.addEventListener('change',refresh);courseSearch.addEventListener('input',refresh);document.getElementById('auto-section-number').addEventListener('click',()=>{pickAutomaticSection();refresh();});
 form.addEventListener('submit',event=>{if(submit.disabled)event.preventDefault();});form.addEventListener('reset',()=>setTimeout(()=>{dayButtons.forEach(button=>button.setAttribute('aria-pressed','false'));meetingDays.value='';resetDownstream();pickAutomaticSection();refresh();},0));
 refresh();if(course.value){pickAutomaticSection();refresh();}
})();
</script>
