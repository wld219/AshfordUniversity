-- Extend attendance labels without changing or removing existing records.
-- Apply before enabling the Late and Excused Faculty controls.
ALTER TABLE Attendance
    MODIFY Present_Absent ENUM('Present', 'Absent', 'Late', 'Excused') NOT NULL;
