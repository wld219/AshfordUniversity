<?php

declare(strict_types=1);

require_once '../config/database.php';
require_once '../includes/layout.php';
require_once '../includes/functions.php';
require_once '../includes/helpers.php';

require_role(['Student']);

/*
 * Read-only master schedule view for students. Shows only information that
 * is already approved for display (course, section, instructor name,
 * meeting time, room, availability). No student records are exposed.
 */

$semesters = student_portal_semesters($pdo);

$departments = all_rows($pdo, 'SELECT dept_ID, dept_Name FROM Department ORDER BY dept_Name');
$semesterID = student_portal_selected_semester_id($semesters, get_int('semester')) ?? 0;
$semesterName = '';
foreach ($semesters as $term) if ((int)$term['semester_ID'] === $semesterID) $semesterName = (string)$term['semester_Name'];
$filterDepartment = get_int('dept');
$filterDay = get_str('day', 12);
$filterCourse = get_str('q', 100);
if ($filterCourse === '') $filterCourse = get_str('course', 100);
$filterSeats = get_str('seats', 20);
$sections = $semesterID > 0 ? master_schedule_display_rows($pdo, $semesterID) : [];
if ($filterDepartment !== null) $sections = array_values(array_filter($sections, static fn(array $r): bool => (int)$r['dept_ID'] === $filterDepartment));
if ($filterDay !== '') $sections = array_values(array_filter($sections, static fn(array $r): bool => in_array($filterDay, $r['days'] ?? [], true)));
if ($filterCourse !== '') $sections = array_values(array_filter($sections, static fn(array $r): bool => stripos((string)$r['course_Name'],$filterCourse)!==false || stripos((string)$r['course_ID'],$filterCourse)!==false || stripos((string)$r['CRN'],$filterCourse)!==false || stripos((string)$r['faculty_Name'],$filterCourse)!==false));
if (in_array($filterSeats, ['Empty','Below Minimum','Open','Full','Canceled'], true)) $sections = array_values(array_filter($sections, static fn(array $r): bool => $r['enrollment_Status'] === $filterSeats));
$sortFields = ['crn'=>'CRN','course_id'=>'course_ID','credits'=>'course_Credits','course_name'=>'course_Name','section'=>'section_No','instructor'=>'faculty_Name','room'=>'room_Label','days'=>'days','time'=>'start_Time','department'=>'dept_Name','minimum'=>'minimum_enrollment','available'=>'remaining_Seats','capacity'=>'maximum_enrollment','enrolled'=>'enrolled','mode'=>'instruction_Mode','status'=>'schedule_Status','enrollment_status'=>'enrollment_Status'];
$sort = get_str('sort', 30); if (!isset($sortFields[$sort])) $sort='crn';
$direction = strtolower(get_str('direction', 4))==='desc'?'desc':'asc'; $sortField=$sortFields[$sort];
usort($sections, static function(array $a,array $b) use($sortField,$direction): int { $x=$a[$sortField]??'';$y=$b[$sortField]??'';if(is_array($x))$x=implode(', ',$x);if(is_array($y))$y=implode(', ',$y);$c=is_numeric($x)&&is_numeric($y)?((float)$x<=>(float)$y):strnatcasecmp((string)$x,(string)$y);if($c===0)$c=(int)$a['CRN']<=>(int)$b['CRN'];return $direction==='desc'?- $c:$c; });
$csvRow = static fn(array $r): array => ['CRN'=>$r['CRN'],'Course ID'=>$r['course_ID'],'Credits'=>$r['course_Credits'],'Course Name'=>$r['course_Name'],'Section ID'=>str_pad((string)$r['section_No'],2,'0',STR_PAD_LEFT),'Instructor'=>$r['faculty_Name'],'Room'=>$r['room_Label']??'Unassigned','Days'=>implode(', ',$r['days']??[]),'Meeting Time'=>format_time_range($r['start_Time']??null,$r['end_Time']??null),'Department'=>$r['dept_Name'],'Minimum Enrollment'=>5,'Available Seats'=>$r['remaining_Seats'],'Seat Capacity'=>$r['maximum_enrollment'],'Actual Enrollment'=>$r['enrolled'],'Mode'=>$r['instruction_Mode'],'Schedule Status'=>$r['schedule_Status'],'Enrollment Status'=>$r['enrollment_Status']];
if (get_str('export',10)==='csv') { $headers=array_keys($csvRow($sections[0]??array_fill_keys(['CRN','course_ID','course_Credits','course_Name','section_No','faculty_Name','room_Label','days','start_Time','end_Time','dept_Name','remaining_Seats','maximum_enrollment','enrolled','instruction_Mode','schedule_Status','enrollment_Status'],''))); csv_export($headers,array_map($csvRow,$sections),'ashford_master_schedule_student'); }
$totalSections=count($sections);$perPage=50;$totalPages=max(1,(int)ceil($totalSections/$perPage));$pageNumber=max(1,min($totalPages,get_int('page')??1));$sections=array_slice($sections,($pageNumber-1)*$perPage,$perPage);
$pageUrl=static function(int $page):string{$q=$_GET;$q['page']=$page;return 'master-schedule.php?'.http_build_query($q);};
$sortUrl=static function(string $key) use($sort,$direction):string{$q=$_GET;$q['sort']=$key;$q['direction']=($sort===$key&&$direction==='asc')?'desc':'asc';$q['page']=1;return 'master-schedule.php?'.http_build_query($q);};
$visibleCourseIDs=array_values(array_unique(array_map(static fn(array $r):string=>(string)$r['course_ID'],$sections)));
$courseDetails=[];
if($visibleCourseIDs!==[]){$marks=implode(',',array_fill(0,count($visibleCourseIDs),'?'));$detailRows=all_rows($pdo,"SELECT c.course_ID,c.course_Name,c.course_Credits,c.course_DSC,c.course_Type FROM Course c WHERE c.course_ID IN ($marks)",$visibleCourseIDs);foreach($detailRows as $row){$row['prerequisites']=[];$courseDetails[(string)$row['course_ID']]=$row;}$prereqRows=all_rows($pdo,"SELECT cp.course_ID,cp.prerequisite_course_ID,cp.min_Grade_Req,p.course_Name AS prerequisite_Name,p.course_Type AS prerequisite_Type FROM Course_Prerequisite cp JOIN Course p ON p.course_ID=cp.prerequisite_course_ID WHERE cp.course_ID IN ($marks) ORDER BY cp.course_ID,cp.prerequisite_course_ID",$visibleCourseIDs);foreach($prereqRows as $row){$id=(string)$row['course_ID'];if(isset($courseDetails[$id]))$courseDetails[$id]['prerequisites'][]=$row;}}

page_start(
	'Master Schedule',
	'Student',
	'master-schedule.php'
);
require_once __DIR__ . '/../includes/demo_schedule_notice.php';
demo_schedule_notice($semesterID);

require_once __DIR__ . '/partials/master_schedule_view.php';

page_end();
