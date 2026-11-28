<?php
/** Read-only integrity audit. Pass the isolated QA application's .env path. */
declare(strict_types=1);
$envFile=$argv[1]??'';
if($envFile===''||!is_file($envFile)){fwrite(STDERR,"Pass the isolated QA application's .env path.\n");exit(2);}
$env=[];
foreach(file($envFile,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) as $line){$line=trim($line);if($line===''||str_starts_with($line,'#')||!str_contains($line,'='))continue;[$k,$v]=explode('=',$line,2);$env[trim($k)]=trim(trim($v),"\"'");}
$db=$env['DB_NAME']??'';
if(!preg_match('/^ashford_university_admin_stress_qa_[0-9]{8}$/',$db)){fwrite(STDERR,"Refusing non-QA database target.\n");exit(3);}
$dsn='mysql:host='.($env['DB_HOST']??'127.0.0.1').';port='.($env['DB_PORT']??'3306').';dbname='.$db.';charset='.($env['DB_CHARSET']??'utf8mb4');
$pdo=new PDO($dsn,$env['DB_USER']??'root',$env['DB_PASS']??'', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
if((string)$pdo->query('SELECT DATABASE()')->fetchColumn()!==$db){fwrite(STDERR,"Connected database mismatch.\n");exit(4);}
function qi(string $s):string{return '`'.str_replace('`','``',$s).'`';}
function check(PDO $pdo,array &$rows,string $id,string $label,string $sql,array $params=[]):void{$q=$pdo->prepare($sql);$q->execute($params);$n=(int)$q->fetchColumn();$rows[]=['id'=>$id,'check'=>$label,'count'=>$n,'status'=>$n===0?'PASS':'FINDING'];}
$rows=[];$tables=$pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
$fk=$pdo->query("SELECT constraint_name,table_name,column_name,referenced_table_name,referenced_column_name,ordinal_position FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND referenced_table_name IS NOT NULL ORDER BY table_name,constraint_name,ordinal_position")->fetchAll();$groups=[];
foreach($fk as $r){$r=array_change_key_case($r,CASE_LOWER);$key=$r['table_name'].'|'.$r['constraint_name'];$groups[$key]['child']=$r['table_name'];$groups[$key]['parent']=$r['referenced_table_name'];$groups[$key]['cols'][]=[$r['column_name'],$r['referenced_column_name']];}
foreach($groups as $g){$on=[];$not=[];foreach($g['cols'] as [$c,$p]){$on[]='p.'.qi($p).'=c.'.qi($c);$not[]='c.'.qi($c).' IS NOT NULL';}$sql='SELECT COUNT(*) FROM '.qi($g['child']).' c LEFT JOIN '.qi($g['parent']).' p ON '.implode(' AND ',$on).' WHERE '.implode(' AND ',$not).' AND p.'.qi($g['cols'][0][1]).' IS NULL';check($pdo,$rows,'FK-'.count($rows),'Orphan FK '.$g['child'].' → '.$g['parent'],$sql);}
$uq=$pdo->query("SELECT table_name,index_name,seq_in_index,column_name FROM information_schema.statistics WHERE table_schema=DATABASE() AND non_unique=0 ORDER BY table_name,index_name,seq_in_index")->fetchAll();$uniq=[];
foreach($uq as $r){$r=array_change_key_case($r,CASE_LOWER);$key=$r['table_name'].'|'.$r['index_name'];$uniq[$key]['table']=$r['table_name'];$uniq[$key]['cols'][]=$r['column_name'];}
foreach($uniq as $g){$cols=array_map('qi',$g['cols']);$sql='SELECT COUNT(*) FROM (SELECT '.implode(',',$cols).' FROM '.qi($g['table']).' GROUP BY '.implode(',',$cols).' HAVING COUNT(*)>1) dup';check($pdo,$rows,'UQ-'.count($rows),'Duplicate declared key '.$g['table'].'('.implode(',',$g['cols']).')',$sql);}
$exists=array_flip($tables);
if(isset($exists['Course']))check($pdo,$rows,'DATA-CREDITS','Course credit outside 1–4','SELECT COUNT(*) FROM Course WHERE course_Credits<1 OR course_Credits>4');
if(isset($exists['Course_Prerequisite'])){
 check($pdo,$rows,'PR-SELF','Self prerequisite','SELECT COUNT(*) FROM Course_Prerequisite WHERE course_ID=prerequisite_course_ID');
 $edges=$pdo->query('SELECT course_ID,prerequisite_course_ID FROM Course_Prerequisite')->fetchAll();$graph=[];foreach($edges as $e)$graph[(string)$e['course_ID']][]=(string)$e['prerequisite_course_ID'];$state=[];$cycles=0;$visit=function($n)use(&$visit,&$state,&$graph,&$cycles){if(($state[$n]??0)===1){$cycles++;return;}if(($state[$n]??0)===2)return;$state[$n]=1;foreach($graph[$n]??[] as $to)$visit($to);$state[$n]=2;};foreach(array_keys($graph) as $n)$visit($n);$rows[]=['id'=>'PR-CYCLE','check'=>'Prerequisite cycles (DFS, cycles may count repeatedly)','count'=>$cycles,'status'=>$cycles===0?'PASS':'FINDING'];
}
if(isset($exists['Course_Section'])){
 check($pdo,$rows,'SEC-DUP','Duplicate course/semester/section number','SELECT COUNT(*) FROM (SELECT course_ID,semester_ID,section_No FROM Course_Section GROUP BY course_ID,semester_ID,section_No HAVING COUNT(*)>1) x');
 check($pdo,$rows,'SEC-SEATS-NEG','Negative section available seats','SELECT COUNT(*) FROM Course_Section WHERE available_Seats<0');
 check($pdo,$rows,'SEC-SAT','Saturday section records','SELECT COUNT(*) FROM Course_Section cs JOIN Time_Slot_Day td ON td.time_Slot_ID=cs.time_Slot_ID JOIN Day d ON d.day_ID=td.day_ID WHERE d.day_Of_Week="Saturday"');
 check($pdo,$rows,'SEC-INACTIVE-FAC','Sections assigned to inactive/missing faculty','SELECT COUNT(*) FROM Course_Section cs LEFT JOIN User u ON u.user_ID=cs.faculty_ID WHERE u.user_ID IS NULL OR u.is_active=0');
 check($pdo,$rows,'SEC-DEPT-FAC','Sections where faculty lacks course department membership','SELECT COUNT(*) FROM Course_Section cs JOIN Course c ON c.course_ID=cs.course_ID LEFT JOIN Faculty_Department fd ON fd.faculty_ID=cs.faculty_ID AND fd.dept_ID=c.dept_ID WHERE fd.faculty_ID IS NULL');
 check($pdo,$rows,'SEC-ENROLL-OVER','Enrollment count exceeds physical room capacity','SELECT COUNT(*) FROM (SELECT cs.CRN,cs.semester_ID,COUNT(e.student_ID) enrolled,COALESCE(l.avail_Seats,b.no_Of_Workstations,0) cap FROM Course_Section cs LEFT JOIN Enrollment e ON e.CRN=cs.CRN AND e.semester_ID=cs.semester_ID LEFT JOIN Lecture l ON l.lecture_ID=cs.lecture_ID LEFT JOIN Lab b ON b.lab_ID=cs.lab_ID GROUP BY cs.CRN,cs.semester_ID,cap HAVING enrolled>cap) x');
 check($pdo,$rows,'SEC-SEAT-AVAIL','available_Seats differs from capacity minus enrollment (review semantics)','SELECT COUNT(*) FROM (SELECT cs.CRN,cs.semester_ID,cs.available_Seats,COALESCE(l.avail_Seats,b.no_Of_Workstations,0) cap,COUNT(e.student_ID) enrolled FROM Course_Section cs LEFT JOIN Enrollment e ON e.CRN=cs.CRN AND e.semester_ID=cs.semester_ID LEFT JOIN Lecture l ON l.lecture_ID=cs.lecture_ID LEFT JOIN Lab b ON b.lab_ID=cs.lab_ID GROUP BY cs.CRN,cs.semester_ID,cs.available_Seats,cap HAVING available_Seats<>GREATEST(cap-enrolled,0)) x');
 $pair="SELECT COUNT(*) FROM Course_Section a JOIN Course_Section b ON a.CRN<b.CRN AND a.semester_ID=b.semester_ID AND a.is_Cancelled=0 AND b.is_Cancelled=0 JOIN Time_Slot_Day ad ON ad.time_Slot_ID=a.time_Slot_ID JOIN Time_Slot_Day bd ON bd.time_Slot_ID=b.time_Slot_ID AND bd.day_ID=ad.day_ID JOIN Time_Slot_Period ap ON ap.time_Slot_ID=a.time_Slot_ID JOIN Period at ON at.period_ID=ap.period_ID JOIN Time_Slot_Period bp ON bp.time_Slot_ID=b.time_Slot_ID JOIN Period bt ON bt.period_ID=bp.period_ID AND at.start_Time<bt.end_Time AND bt.start_Time<at.end_Time";
 check($pdo,$rows,'SEC-FAC-CONFLICT','Overlapping active assignments for same instructor',$pair.' WHERE a.faculty_ID=b.faculty_ID');
 check($pdo,$rows,'SEC-ROOM-CONFLICT','Overlapping active assignments for same physical room',$pair.' AND ((a.lecture_ID IS NOT NULL AND a.lecture_ID=b.lecture_ID) OR (a.lab_ID IS NOT NULL AND a.lab_ID=b.lab_ID))');
}
if(isset($exists['Enrollment']))check($pdo,$rows,'ENR-ORPHAN-ROLE','Enrollment student lacks Student role row','SELECT COUNT(*) FROM Enrollment e LEFT JOIN Student s ON s.student_ID=e.student_ID WHERE s.student_ID IS NULL');
if(isset($exists['User'])&&isset($exists['Login'])){
 check($pdo,$rows,'USER-LOGIN','Users missing Login row','SELECT COUNT(*) FROM User u LEFT JOIN Login l ON l.user_ID=u.user_ID WHERE l.user_ID IS NULL');
 check($pdo,$rows,'LOGIN-USER','Login rows without User','SELECT COUNT(*) FROM Login l LEFT JOIN User u ON u.user_ID=l.user_ID WHERE u.user_ID IS NULL');
 check($pdo,$rows,'LOGIN-ROLE','Login/User role mismatch','SELECT COUNT(*) FROM Login l JOIN User u ON u.user_ID=l.user_ID WHERE l.user_Type<>u.user_Type');
 check($pdo,$rows,'USER-ROLE-ROW','Missing role-specific record','SELECT COUNT(*) FROM User u LEFT JOIN Student s ON s.student_ID=u.user_ID LEFT JOIN Faculty f ON f.faculty_ID=u.user_ID LEFT JOIN Admin a ON a.user_ID=u.user_ID LEFT JOIN StatStaff st ON st.user_ID=u.user_ID WHERE (u.user_Type="Student" AND s.student_ID IS NULL) OR (u.user_Type="Faculty" AND f.faculty_ID IS NULL) OR (u.user_Type="Admin" AND a.user_ID IS NULL) OR (u.user_Type="StatStaff" AND st.user_ID IS NULL)');
 check($pdo,$rows,'USER-ROLE-MULTI','Users with multiple role-specific records','SELECT COUNT(*) FROM (SELECT u.user_ID,(s.student_ID IS NOT NULL)+(f.faculty_ID IS NOT NULL)+(a.user_ID IS NOT NULL)+(st.user_ID IS NOT NULL) roles FROM User u LEFT JOIN Student s ON s.student_ID=u.user_ID LEFT JOIN Faculty f ON f.faculty_ID=u.user_ID LEFT JOIN Admin a ON a.user_ID=u.user_ID LEFT JOIN StatStaff st ON st.user_ID=u.user_ID HAVING roles<>1) x');
 check($pdo,$rows,'ADMIN-PT','Administrators not Full-Time per SRS','SELECT COUNT(*) FROM Admin WHERE employment_Status<>"Full-Time" OR is_full_time=0');
}
foreach($rows as $r)echo implode("\t",[$r['id'],$r['status'],$r['count'],$r['check']])."\n";
