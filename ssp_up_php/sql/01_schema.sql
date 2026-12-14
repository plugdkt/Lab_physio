/* MariaDB: the 18 normalized tables (a copy of AppDoc rebuilt by the app after each save, for reports in plain SQL).
   Same tables as Sql/01_schema.sql for SQL Server. Safe to run again: creates only what is missing. */
CREATE TABLE IF NOT EXISTS `Teacher` (
  `TeacherId` VARCHAR(20) NOT NULL,
  `Name` VARCHAR(200) NOT NULL DEFAULT '',
  `IsWorking` TINYINT(1) NOT NULL DEFAULT 1,
  `SortOrder` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`TeacherId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `Room` (
  `RoomId` VARCHAR(40) NOT NULL,
  `Code` VARCHAR(40) NOT NULL,
  `RoomType` VARCHAR(10) NOT NULL DEFAULT 'lab',
  `Capacity` INT NULL,
  `Note` VARCHAR(400) NOT NULL DEFAULT '',
  `SortOrder` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`RoomId`),
  UNIQUE KEY `UQ_Room_Code` (`Code`),
  CONSTRAINT `CK_Room_Type` CHECK (`RoomType`='lab' OR `RoomType`='lec')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `Course` (
  `CourseId` VARCHAR(40) NOT NULL,
  `Code` VARCHAR(20) NOT NULL,
  `Name` VARCHAR(300) NOT NULL DEFAULT '',
  `IsMedFaculty` TINYINT(1) NOT NULL DEFAULT 0,
  `SortOrder` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`CourseId`),
  UNIQUE KEY `UQ_Course_Code` (`Code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `Topic` (
  `TopicId` VARCHAR(40) NOT NULL,
  `CourseId` VARCHAR(40) NOT NULL,
  `Name` VARCHAR(300) NOT NULL,
  `Kind` VARCHAR(10) NOT NULL DEFAULT 'lab',
  `Hours` DECIMAL(5,2) NULL,
  `WeekNo` INT NULL,
  `SortOrder` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`TopicId`),
  CONSTRAINT `FK_Topic_Course` FOREIGN KEY (`CourseId`) REFERENCES `Course` (`CourseId`) ON DELETE CASCADE,
  CONSTRAINT `CK_Topic_Kind` CHECK (`Kind`='lec' OR `Kind`='lab')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `TopicDefaultLecturer` (
  `TopicId` VARCHAR(40) NOT NULL,
  `TeacherId` VARCHAR(20) NOT NULL,
  `Seq` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`TopicId`,`TeacherId`),
  CONSTRAINT `FK_TDL_Teacher` FOREIGN KEY (`TeacherId`) REFERENCES `Teacher` (`TeacherId`),
  CONSTRAINT `FK_TDL_Topic` FOREIGN KEY (`TopicId`) REFERENCES `Topic` (`TopicId`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `AppUser` (
  `TeacherId` VARCHAR(20) NOT NULL,
  `UserName` VARCHAR(100) NOT NULL,
  `PasswordHash` CHAR(64) NULL,
  `PasswordSalt` VARCHAR(64) NULL,
  `Role` VARCHAR(10) NOT NULL DEFAULT 'teacher',
  PRIMARY KEY (`TeacherId`),
  UNIQUE KEY `UQ_AppUser_UserName` (`UserName`),
  CONSTRAINT `FK_AppUser_Teacher` FOREIGN KEY (`TeacherId`) REFERENCES `Teacher` (`TeacherId`) ON DELETE CASCADE,
  CONSTRAINT `CK_AppUser_Role` CHECK (`Role`='teacher' OR `Role`='admin')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `Term` (
  `TermId` VARCHAR(40) NOT NULL,
  `AcadYear` INT NOT NULL,
  `Semester` VARCHAR(5) NOT NULL,
  `StartDate` DATE NULL,
  `Trials` INT NOT NULL DEFAULT 400,
  `RandomSeed` INT NULL,
  `IsStale` TINYINT(1) NOT NULL DEFAULT 0,
  `IsLocked` TINYINT(1) NOT NULL DEFAULT 0,
  `Note` VARCHAR(400) NOT NULL DEFAULT '',
  PRIMARY KEY (`TermId`),
  UNIQUE KEY `UQ_Term_YearSem` (`AcadYear`,`Semester`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `TermHoliday` (
  `TermId` VARCHAR(40) NOT NULL,
  `HolidayDate` DATE NOT NULL,
  PRIMARY KEY (`TermId`,`HolidayDate`),
  CONSTRAINT `FK_TH_Term` FOREIGN KEY (`TermId`) REFERENCES `Term` (`TermId`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `TermTeacher` (
  `TermId` VARCHAR(40) NOT NULL,
  `TeacherId` VARCHAR(20) NOT NULL,
  `IsActive` TINYINT(1) NOT NULL DEFAULT 1,
  `SortOrder` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`TermId`,`TeacherId`),
  CONSTRAINT `FK_TT_Teacher` FOREIGN KEY (`TeacherId`) REFERENCES `Teacher` (`TeacherId`),
  CONSTRAINT `FK_TT_Term` FOREIGN KEY (`TermId`) REFERENCES `Term` (`TermId`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `TermTeacherOffWeek` (
  `TermId` VARCHAR(40) NOT NULL,
  `TeacherId` VARCHAR(20) NOT NULL,
  `WeekNo` INT NOT NULL,
  PRIMARY KEY (`TermId`,`TeacherId`,`WeekNo`),
  CONSTRAINT `FK_TTO_TT` FOREIGN KEY (`TermId`,`TeacherId`) REFERENCES `TermTeacher` (`TermId`,`TeacherId`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `Section` (
  `TermId` VARCHAR(40) NOT NULL,
  `SectionId` VARCHAR(40) NOT NULL,
  `CourseCode` VARCHAR(20) NULL,
  `SecNo` VARCHAR(10) NOT NULL DEFAULT '',
  `Label` VARCHAR(200) NOT NULL DEFAULT '',
  `Students` INT NULL,
  `ManagerId` VARCHAR(20) NULL,
  `HasLab` TINYINT(1) NOT NULL DEFAULT 1,
  `LabGroups` INT NULL,
  `LabStaff` INT NULL,
  `LabRoomCode` VARCHAR(40) NULL,
  `LabDay` TINYINT UNSIGNED NULL,
  `LabSlot` CHAR(1) NULL,
  `LabStart` TIME NULL,
  `LabEnd` TIME NULL,
  `SortOrder` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`TermId`,`SectionId`),
  CONSTRAINT `FK_Section_Course` FOREIGN KEY (`CourseCode`) REFERENCES `Course` (`Code`),
  CONSTRAINT `FK_Section_Manager` FOREIGN KEY (`ManagerId`) REFERENCES `Teacher` (`TeacherId`),
  CONSTRAINT `FK_Section_Term` FOREIGN KEY (`TermId`) REFERENCES `Term` (`TermId`) ON DELETE CASCADE,
  CONSTRAINT `CK_Section_Day` CHECK (`LabDay`>=(0) AND `LabDay`<=(4)),
  CONSTRAINT `CK_Section_Slot` CHECK (`LabSlot`='E' OR `LabSlot`='A' OR `LabSlot`='M')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `Lecture` (
  `TermId` VARCHAR(40) NOT NULL,
  `LectureId` VARCHAR(40) NOT NULL,
  `CourseCode` VARCHAR(20) NULL,
  `SectionId` VARCHAR(40) NULL,
  `Label` VARCHAR(200) NOT NULL DEFAULT '',
  `RoomCode` VARCHAR(40) NULL,
  `DayOfWeek` TINYINT UNSIGNED NULL,
  `StartTime` TIME NULL,
  `EndTime` TIME NULL,
  `SortOrder` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`TermId`,`LectureId`),
  CONSTRAINT `FK_Lecture_Course` FOREIGN KEY (`CourseCode`) REFERENCES `Course` (`Code`),
  CONSTRAINT `FK_Lecture_Section` FOREIGN KEY (`TermId`,`SectionId`) REFERENCES `Section` (`TermId`,`SectionId`),
  CONSTRAINT `FK_Lecture_Term` FOREIGN KEY (`TermId`) REFERENCES `Term` (`TermId`) ON DELETE CASCADE,
  CONSTRAINT `CK_Lecture_Day` CHECK (`DayOfWeek`>=(0) AND `DayOfWeek`<=(4))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `LecturePlan` (
  `TermId` VARCHAR(40) NOT NULL,
  `TopicId` VARCHAR(40) NOT NULL,
  `WeekNo` INT NULL,
  `AtDay` TINYINT UNSIGNED NULL,
  `AtStart` TIME NULL,
  `AtEnd` TIME NULL,
  PRIMARY KEY (`TermId`,`TopicId`),
  CONSTRAINT `FK_LP_Term` FOREIGN KEY (`TermId`) REFERENCES `Term` (`TermId`) ON DELETE CASCADE,
  CONSTRAINT `FK_LP_Topic` FOREIGN KEY (`TopicId`) REFERENCES `Topic` (`TopicId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `LecturePlanLecturer` (
  `TermId` VARCHAR(40) NOT NULL,
  `TopicId` VARCHAR(40) NOT NULL,
  `TeacherId` VARCHAR(20) NOT NULL,
  `Seq` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`TermId`,`TopicId`,`TeacherId`),
  CONSTRAINT `FK_LPL_LP` FOREIGN KEY (`TermId`,`TopicId`) REFERENCES `LecturePlan` (`TermId`,`TopicId`) ON DELETE CASCADE,
  CONSTRAINT `FK_LPL_Teacher` FOREIGN KEY (`TeacherId`) REFERENCES `Teacher` (`TeacherId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `LabPlan` (
  `TermId` VARCHAR(40) NOT NULL,
  `TopicId` VARCHAR(40) NOT NULL,
  `WeekNo` INT NULL,
  `LeadTeacherId` VARCHAR(20) NULL,
  `AtDay` TINYINT UNSIGNED NULL,
  `AtStart` TIME NULL,
  `AtEnd` TIME NULL,
  PRIMARY KEY (`TermId`,`TopicId`),
  CONSTRAINT `FK_LabP_Lead` FOREIGN KEY (`LeadTeacherId`) REFERENCES `Teacher` (`TeacherId`),
  CONSTRAINT `FK_LabP_Term` FOREIGN KEY (`TermId`) REFERENCES `Term` (`TermId`) ON DELETE CASCADE,
  CONSTRAINT `FK_LabP_Topic` FOREIGN KEY (`TopicId`) REFERENCES `Topic` (`TopicId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `LabPlanRoom` (
  `TermId` VARCHAR(40) NOT NULL,
  `TopicId` VARCHAR(40) NOT NULL,
  `RoomCode` VARCHAR(40) NOT NULL,
  `LeadTeacherId` VARCHAR(20) NULL,
  PRIMARY KEY (`TermId`,`TopicId`,`RoomCode`),
  CONSTRAINT `FK_LPR_LabP` FOREIGN KEY (`TermId`,`TopicId`) REFERENCES `LabPlan` (`TermId`,`TopicId`) ON DELETE CASCADE,
  CONSTRAINT `FK_LPR_Lead` FOREIGN KEY (`LeadTeacherId`) REFERENCES `Teacher` (`TeacherId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `Assignment` (
  `TermId` VARCHAR(40) NOT NULL,
  `TopicId` VARCHAR(40) NOT NULL,
  `SectionId` VARCHAR(40) NOT NULL,
  `IsLocked` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`TermId`,`TopicId`,`SectionId`),
  CONSTRAINT `FK_Asg_Section` FOREIGN KEY (`TermId`,`SectionId`) REFERENCES `Section` (`TermId`,`SectionId`) ON DELETE CASCADE,
  CONSTRAINT `FK_Asg_Topic` FOREIGN KEY (`TopicId`) REFERENCES `Topic` (`TopicId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `AssignmentStaff` (
  `TermId` VARCHAR(40) NOT NULL,
  `TopicId` VARCHAR(40) NOT NULL,
  `SectionId` VARCHAR(40) NOT NULL,
  `TeacherId` VARCHAR(20) NOT NULL,
  `Seq` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`TermId`,`TopicId`,`SectionId`,`TeacherId`),
  CONSTRAINT `FK_AS_Asg` FOREIGN KEY (`TermId`,`TopicId`,`SectionId`) REFERENCES `Assignment` (`TermId`,`TopicId`,`SectionId`) ON DELETE CASCADE,
  CONSTRAINT `FK_AS_Teacher` FOREIGN KEY (`TeacherId`) REFERENCES `Teacher` (`TeacherId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

