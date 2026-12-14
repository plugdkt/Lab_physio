<?php
declare(strict_types=1);

/**
 * Rebuilds the 18 normalized MariaDB tables from AppDoc (source of truth),
 * so plain SQL queries and reports always match the web app.
 */
final class Projector
{
    /** @var Db */
    private $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /**
     * Rebuild all 18 normalized tables from AppDoc.
     * Returns total rows inserted.
     */
    public function rebuild(): int
    {
        $pdo = $this->db->pdo();

        // Load all AppDoc rows grouped by collection
        $cols = [];
        foreach ($this->db->getAllDocs() as $row) {
            $data = json_decode($row['Json'], true);
            if (is_array($data)) {
                $cols[$row['Col']][$row['DocId']] = $data;
            }
        }

        $totalRows = 0;

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $pdo->beginTransaction();
        try {
            // Clear child-to-parent
            $tables = [
                'AssignmentStaff', 'Assignment',
                'LabPlanRoom', 'LabPlan',
                'LecturePlanLecturer', 'LecturePlan',
                'Lecture', 'Section',
                'TermTeacherOffWeek', 'TermTeacher', 'TermHoliday', 'Term',
                'AppUser', 'TopicDefaultLecturer', 'Topic', 'Course', 'Room', 'Teacher',
            ];
            foreach ($tables as $tb) {
                $pdo->exec("DELETE FROM `{$tb}`");
            }

            // 1. Teacher
            $teacherIds = [];
            $st = $pdo->prepare('INSERT INTO `Teacher` (`TeacherId`,`Name`,`IsWorking`,`SortOrder`) VALUES (?,?,?,?)');
            foreach ($cols['teachers'] ?? [] as $docId => $d) {
                $id = self::str($d['id'] ?? $docId, 20);
                if ($id === '' || isset($teacherIds[$id])) {
                    continue;
                }
                $teacherIds[$id] = true;
                $st->execute([
                    $id,
                    self::str($d['name'] ?? '', 200),
                    (isset($d['work']) && $d['work'] === false) ? 0 : 1,
                    (int)($d['ord'] ?? 0),
                ]);
                $totalRows++;
            }

            // 2. Room
            $seenRoomCode = [];
            $st = $pdo->prepare('INSERT INTO `Room` (`RoomId`,`Code`,`RoomType`,`Capacity`,`Note`,`SortOrder`) VALUES (?,?,?,?,?,?)');
            foreach ($cols['rooms'] ?? [] as $docId => $d) {
                $id = self::str($d['id'] ?? $docId, 40);
                $code = self::str($d['code'] ?? '', 40);
                if ($id === '' || $code === '' || isset($seenRoomCode[strtolower($code)])) {
                    continue;
                }
                $seenRoomCode[strtolower($code)] = true;
                $type = ($d['type'] ?? 'lab') === 'lec' ? 'lec' : 'lab';
                $st->execute([
                    $id,
                    $code,
                    $type,
                    self::nullInt($d['cap'] ?? null),
                    self::str($d['note'] ?? '', 400),
                    (int)($d['ord'] ?? 0),
                ]);
                $totalRows++;
            }

            // 3. Course
            $courseIds = [];
            $courseCodes = [];
            $st = $pdo->prepare('INSERT INTO `Course` (`CourseId`,`Code`,`Name`,`IsMedFaculty`,`SortOrder`) VALUES (?,?,?,?,?)');
            foreach ($cols['courses'] ?? [] as $docId => $d) {
                $id = self::str($d['id'] ?? $docId, 40);
                $code = self::str($d['code'] ?? '', 20);
                if ($id === '' || $code === '' || isset($courseIds[$id]) || isset($courseCodes[strtolower($code)])) {
                    continue;
                }
                $courseIds[$id] = true;
                $courseCodes[strtolower($code)] = $code;
                $st->execute([
                    $id,
                    $code,
                    self::str($d['name'] ?? '', 300),
                    !empty($d['med']) ? 1 : 0,
                    (int)($d['ord'] ?? 0),
                ]);
                $totalRows++;
            }

            // 4. Topic + 5. TopicDefaultLecturer
            $topicIds = [];
            $stTopic = $pdo->prepare('INSERT INTO `Topic` (`TopicId`,`CourseId`,`Name`,`Kind`,`Hours`,`WeekNo`,`SortOrder`) VALUES (?,?,?,?,?,?,?)');
            $stTdl = $pdo->prepare('INSERT INTO `TopicDefaultLecturer` (`TopicId`,`TeacherId`,`Seq`) VALUES (?,?,?)');
            foreach ($cols['topics'] ?? [] as $docId => $d) {
                $id = self::str($d['id'] ?? $docId, 40);
                $cid = self::str($d['course'] ?? '', 40);
                if ($id === '' || !isset($courseIds[$cid]) || isset($topicIds[$id])) {
                    continue;
                }
                $topicIds[$id] = true;
                $kind = ($d['kind'] ?? 'lab') === 'lec' ? 'lec' : 'lab';
                $stTopic->execute([
                    $id,
                    $cid,
                    self::str($d['name'] ?? '', 300),
                    $kind,
                    self::nullDec($d['hrs'] ?? null),
                    self::nullInt($d['week'] ?? null),
                    (int)($d['ord'] ?? 0),
                ]);
                $totalRows++;

                if (!empty($d['by']) && is_array($d['by'])) {
                    $seen = [];
                    $seq = 0;
                    foreach ($d['by'] as $tid) {
                        $tid = self::str($tid, 20);
                        if ($tid === '' || !isset($teacherIds[$tid]) || isset($seen[$tid])) {
                            continue;
                        }
                        $seen[$tid] = true;
                        $stTdl->execute([$id, $tid, $seq++]);
                        $totalRows++;
                    }
                }
            }

            // 6. AppUser
            $seenUser = [];
            $st = $pdo->prepare('INSERT INTO `AppUser` (`TeacherId`,`UserName`,`PasswordHash`,`PasswordSalt`,`Role`) VALUES (?,?,?,?,?)');
            foreach ($cols['users'] ?? [] as $docId => $d) {
                $tid = self::str($d['teacher'] ?? $docId, 20);
                $un = self::str($d['user'] ?? '', 100);
                if ($tid === '' || $un === '' || !isset($teacherIds[$tid]) || isset($seenUser[strtolower($un)])) {
                    continue;
                }
                $seenUser[strtolower($un)] = true;
                $hash = self::str($d['hash'] ?? '', 64);
                $salt = self::str($d['salt'] ?? '', 64);
                $role = ($d['role'] ?? 'teacher') === 'admin' ? 'admin' : 'teacher';
                $st->execute([
                    $tid,
                    $un,
                    $hash !== '' ? $hash : null,
                    $salt !== '' ? $salt : null,
                    $role,
                ]);
                $totalRows++;
            }

            // 7. Term + 8. TermHoliday
            $termIds = [];
            $seenYearSem = [];
            $stTerm = $pdo->prepare(
                'INSERT INTO `Term` (`TermId`,`AcadYear`,`Semester`,`StartDate`,`Trials`,`RandomSeed`,`IsStale`,`IsLocked`,`Note`) ' .
                'VALUES (?,?,?,?,?,?,?,?,?)'
            );
            $stHol = $pdo->prepare('INSERT IGNORE INTO `TermHoliday` (`TermId`,`HolidayDate`) VALUES (?,?)');
            foreach ($cols['terms'] ?? [] as $docId => $d) {
                $tid = self::str($d['id'] ?? $docId, 40);
                $year = (int)($d['year'] ?? 0);
                $sem = self::str($d['sem'] ?? '1', 5);
                $ysKey = $year . '|' . $sem;
                if ($tid === '' || $year <= 0 || isset($termIds[$tid]) || isset($seenYearSem[$ysKey])) {
                    continue;
                }
                $termIds[$tid] = true;
                $seenYearSem[$ysKey] = true;
                $set = is_array($d['set'] ?? null) ? $d['set'] : [];
                $stTerm->execute([
                    $tid,
                    $year,
                    $sem,
                    self::nullDate($set['start'] ?? null),
                    (int)($set['trials'] ?? 400),
                    self::nullInt($d['seed'] ?? null),
                    !empty($d['stale']) ? 1 : 0,
                    !empty($d['locked']) ? 1 : 0,
                    self::str($d['note'] ?? '', 400),
                ]);
                $totalRows++;

                if (!empty($set['holidays']) && is_array($set['holidays'])) {
                    foreach ($set['holidays'] as $h) {
                        $hd = self::nullDate($h);
                        if ($hd !== null) {
                            $stHol->execute([$tid, $hd]);
                            $totalRows++;
                        }
                    }
                }
            }

            // 9. TermTeacher + 10. TermTeacherOffWeek
            $stTT = $pdo->prepare('INSERT IGNORE INTO `TermTeacher` (`TermId`,`TeacherId`,`IsActive`,`SortOrder`) VALUES (?,?,?,?)');
            $stOff = $pdo->prepare('INSERT IGNORE INTO `TermTeacherOffWeek` (`TermId`,`TeacherId`,`WeekNo`) VALUES (?,?,?)');
            foreach ($cols['term_teachers'] ?? [] as $d) {
                $termId = self::str($d['term'] ?? '', 40);
                $teacherId = self::str($d['teacher'] ?? '', 20);
                if (!isset($termIds[$termId], $teacherIds[$teacherId])) {
                    continue;
                }
                $stTT->execute([
                    $termId,
                    $teacherId,
                    !empty($d['active']) ? 1 : 0,
                    (int)($d['ord'] ?? 0),
                ]);
                $totalRows++;

                if (!empty($d['off']) && is_array($d['off'])) {
                    foreach ($d['off'] as $w) {
                        $wn = (int)$w;
                        if ($wn > 0) {
                            $stOff->execute([$termId, $teacherId, $wn]);
                            $totalRows++;
                        }
                    }
                }
            }

            // 11. Section
            $sectionKeys = [];
            $st = $pdo->prepare(
                'INSERT IGNORE INTO `Section` (`TermId`,`SectionId`,`CourseCode`,`SecNo`,`Label`,`Students`,`ManagerId`,' .
                '`HasLab`,`LabGroups`,`LabStaff`,`LabRoomCode`,`LabDay`,`LabSlot`,`LabStart`,`LabEnd`,`SortOrder`) ' .
                'VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            foreach ($cols['sections'] ?? [] as $d) {
                $termId = self::str($d['term'] ?? '', 40);
                $secId = self::str($d['id'] ?? '', 40);
                if (!isset($termIds[$termId]) || $secId === '') {
                    continue;
                }
                $sectionKeys[$termId . '|' . $secId] = true;
                $cCode = self::str($d['course'] ?? '', 20);
                $cCodeVal = ($cCode !== '' && isset($courseCodes[strtolower($cCode)])) ? $courseCodes[strtolower($cCode)] : null;
                $mgr = self::str($d['mgr'] ?? '', 20);
                $mgrVal = ($mgr !== '' && isset($teacherIds[$mgr])) ? $mgr : null;
                $day = self::nullDay($d['day'] ?? null);
                $slot = self::nullSlot($d['slot'] ?? null);

                $st->execute([
                    $termId,
                    $secId,
                    $cCodeVal,
                    self::str($d['sec'] ?? '', 10),
                    self::str($d['label'] ?? '', 200),
                    self::nullInt($d['n'] ?? null),
                    $mgrVal,
                    (isset($d['lab']) && $d['lab'] === false) ? 0 : 1,
                    self::nullInt($d['groups'] ?? null),
                    self::nullInt($d['staff'] ?? null),
                    self::nullStr($d['room'] ?? null, 40),
                    $day,
                    $slot,
                    self::nullTime($d['t0'] ?? null),
                    self::nullTime($d['t1'] ?? null),
                    (int)($d['ord'] ?? 0),
                ]);
                $totalRows++;
            }

            // 12. Lecture
            $st = $pdo->prepare(
                'INSERT IGNORE INTO `Lecture` (`TermId`,`LectureId`,`CourseCode`,`SectionId`,`Label`,`RoomCode`,`DayOfWeek`,`StartTime`,`EndTime`,`SortOrder`) ' .
                'VALUES (?,?,?,?,?,?,?,?,?,?)'
            );
            foreach ($cols['lectures'] ?? [] as $d) {
                $termId = self::str($d['term'] ?? '', 40);
                $lecId = self::str($d['id'] ?? '', 40);
                if (!isset($termIds[$termId]) || $lecId === '') {
                    continue;
                }
                $cCode = self::str($d['course'] ?? '', 20);
                $cCodeVal = ($cCode !== '' && isset($courseCodes[strtolower($cCode)])) ? $courseCodes[strtolower($cCode)] : null;
                $sid = self::str($d['sid'] ?? '', 40);
                $sidVal = ($sid !== '' && isset($sectionKeys[$termId . '|' . $sid])) ? $sid : null;

                $st->execute([
                    $termId,
                    $lecId,
                    $cCodeVal,
                    $sidVal,
                    self::str($d['label'] ?? '', 200),
                    self::nullStr($d['room'] ?? null, 40),
                    self::nullDay($d['day'] ?? null),
                    self::nullTime($d['t0'] ?? null),
                    self::nullTime($d['t1'] ?? null),
                    (int)($d['ord'] ?? 0),
                ]);
                $totalRows++;
            }

            // 13. LecturePlan + 14. LecturePlanLecturer
            $stLp = $pdo->prepare('INSERT IGNORE INTO `LecturePlan` (`TermId`,`TopicId`,`WeekNo`,`AtDay`,`AtStart`,`AtEnd`) VALUES (?,?,?,?,?,?)');
            $stLpl = $pdo->prepare('INSERT IGNORE INTO `LecturePlanLecturer` (`TermId`,`TopicId`,`TeacherId`,`Seq`) VALUES (?,?,?,?)');
            foreach ($cols['lec_plans'] ?? [] as $d) {
                $termId = self::str($d['term'] ?? '', 40);
                $topicId = self::str($d['topic'] ?? '', 40);
                if (!isset($termIds[$termId], $topicIds[$topicId])) {
                    continue;
                }
                $at = is_array($d['at'] ?? null) ? $d['at'] : null;
                $stLp->execute([
                    $termId,
                    $topicId,
                    self::nullInt($d['week'] ?? null),
                    $at ? self::nullDay($at['day'] ?? null) : null,
                    $at ? self::nullTime($at['t0'] ?? null) : null,
                    $at ? self::nullTime($at['t1'] ?? null) : null,
                ]);
                $totalRows++;

                if (!empty($d['by']) && is_array($d['by'])) {
                    $seq = 0;
                    foreach ($d['by'] as $tid) {
                        $tid = self::str($tid, 20);
                        if ($tid !== '' && isset($teacherIds[$tid])) {
                            $stLpl->execute([$termId, $topicId, $tid, $seq++]);
                            $totalRows++;
                        }
                    }
                }
            }

            // 15. LabPlan + 16. LabPlanRoom
            $stLabP = $pdo->prepare('INSERT IGNORE INTO `LabPlan` (`TermId`,`TopicId`,`WeekNo`,`LeadTeacherId`,`AtDay`,`AtStart`,`AtEnd`) VALUES (?,?,?,?,?,?,?)');
            $stLabR = $pdo->prepare('INSERT IGNORE INTO `LabPlanRoom` (`TermId`,`TopicId`,`RoomCode`,`LeadTeacherId`) VALUES (?,?,?,?)');
            foreach ($cols['lab_plans'] ?? [] as $d) {
                $termId = self::str($d['term'] ?? '', 40);
                $topicId = self::str($d['topic'] ?? '', 40);
                if (!isset($termIds[$termId], $topicIds[$topicId])) {
                    continue;
                }
                $lead = self::str($d['lec'] ?? '', 20);
                $leadVal = ($lead !== '' && isset($teacherIds[$lead])) ? $lead : null;
                $at = is_array($d['at'] ?? null) ? $d['at'] : null;

                $stLabP->execute([
                    $termId,
                    $topicId,
                    self::nullInt($d['week'] ?? null),
                    $leadVal,
                    $at ? self::nullDay($at['day'] ?? null) : null,
                    $at ? self::nullTime($at['t0'] ?? null) : null,
                    $at ? self::nullTime($at['t1'] ?? null) : null,
                ]);
                $totalRows++;

                if (!empty($d['rooms']) && is_array($d['rooms'])) {
                    foreach ($d['rooms'] as $rc => $rLead) {
                        $rc = self::str((string)$rc, 40);
                        if ($rc === '') {
                            continue;
                        }
                        $rl = self::str((string)$rLead, 20);
                        $rlVal = ($rl !== '' && isset($teacherIds[$rl])) ? $rl : null;
                        $stLabR->execute([$termId, $topicId, $rc, $rlVal]);
                        $totalRows++;
                    }
                }
            }

            // 17. Assignment + 18. AssignmentStaff
            $stAsg = $pdo->prepare('INSERT IGNORE INTO `Assignment` (`TermId`,`TopicId`,`SectionId`,`IsLocked`) VALUES (?,?,?,?)');
            $stAsgS = $pdo->prepare('INSERT IGNORE INTO `AssignmentStaff` (`TermId`,`TopicId`,`SectionId`,`TeacherId`,`Seq`) VALUES (?,?,?,?,?)');
            foreach ($cols['assignments'] ?? [] as $d) {
                $termId = self::str($d['term'] ?? '', 40);
                $key = (string)($d['key'] ?? '');
                $parts = explode('|', $key, 2);
                if (count($parts) !== 2) {
                    continue;
                }
                $topicId = self::str($parts[0], 40);
                $secId = self::str($parts[1], 40);
                if (!isset($termIds[$termId], $topicIds[$topicId], $sectionKeys[$termId . '|' . $secId])) {
                    continue;
                }
                $stAsg->execute([$termId, $topicId, $secId, !empty($d['locked']) ? 1 : 0]);
                $totalRows++;

                if (!empty($d['staff']) && is_array($d['staff'])) {
                    foreach ($d['staff'] as $seq => $tid) {
                        $tid = self::str((string)$tid, 20);
                        if ($tid !== '' && isset($teacherIds[$tid])) {
                            $stAsgS->execute([$termId, $topicId, $secId, $tid, (int)$seq]);
                            $totalRows++;
                        }
                    }
                }
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }

        return $totalRows;
    }

    /** @param mixed $v */
    private static function str($v, int $max): string
    {
        $s = trim((string)($v ?? ''));
        return function_exists('mb_substr') ? mb_substr($s, 0, $max, 'UTF-8') : substr($s, 0, $max);
    }

    /** @param mixed $v */
    private static function nullStr($v, int $max): ?string
    {
        $s = self::str($v, $max);
        return $s === '' ? null : $s;
    }

    /** @param mixed $v */
    private static function nullInt($v): ?int
    {
        if ($v === null || $v === '' || !is_numeric($v)) {
            return null;
        }
        return (int)$v;
    }

    /** @param mixed $v */
    private static function nullDec($v): ?string
    {
        if ($v === null || $v === '' || !is_numeric($v)) {
            return null;
        }
        return number_format((float)$v, 2, '.', '');
    }

    /** @param mixed $v */
    private static function nullDate($v): ?string
    {
        $s = trim((string)($v ?? ''));
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) === 1 ? $s : null;
    }

    /** @param mixed $v */
    private static function nullTime($v): ?string
    {
        $s = trim((string)($v ?? ''));
        if (preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $s) !== 1) {
            return null;
        }
        if (strlen($s) === 4) {
            return '0' . $s . ':00';
        }
        if (strlen($s) === 5) {
            return $s . ':00';
        }
        return $s;
    }

    /** @param mixed $v */
    private static function nullDay($v): ?int
    {
        if ($v === null || $v === '' || !is_numeric($v)) {
            return null;
        }
        $n = (int)$v;
        return ($n >= 0 && $n <= 4) ? $n : null;
    }

    /** @param mixed $v */
    private static function nullSlot($v): ?string
    {
        $s = strtoupper(trim((string)($v ?? '')));
        return in_array($s, ['M', 'A', 'E'], true) ? $s : null;
    }
}
