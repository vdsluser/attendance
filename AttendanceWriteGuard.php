<?php

// Rhymix 2.x, MariaDB. All writers use the master connection until commit.
final class AttendanceWriteGuard
{
    private static $active = false;

    private static function position($db, $day)
    {
        $stmt = $db->query('SELECT 1 FROM attendance WHERE regdate LIKE ? AND greetings <> ? LIMIT 3',
            $day . '%', '^admin_checked^');
        if (!$stmt) throw new RuntimeException('Attendance rank unavailable');
        return count($stmt->fetchAll(PDO::FETCH_NUM));
    }

    public static function run($db, $id, $day, $write)
    {
        $pdo = $db->getHandle();
        $failed = new BaseObject(-1, '출석 처리 중입니다. 잠시 후 다시 시도해 주세요.');
        if (self::$active || $id <= 0 || !preg_match('/^\d{8}$/D', $day)
            || $db->getTransactionLevel() || $pdo->inTransaction()) return $failed;
        self::$active = true;
        $locks = [];
        try {
            $lock = function ($key, $timeout) use ($db, &$locks) {
                $stmt = $db->query('SELECT GET_LOCK(?, ?)', $key, $timeout);
                if (!$stmt) return false;
                $acquired = (int)$stmt->fetchColumn();
                $stmt->closeCursor();
                if ($acquired !== 1) return false;
                $locks[] = $key;
                return true;
            };
            // Different days share the member's running totals.
            if (!$lock('attendance:member:' . $id, 1)) return $failed;
            $position = self::position($db, $day);
            if ($position < 3) {
                if (!$lock('attendance:rank:' . $day, 3)) return $failed;
                $position = self::position($db, $day);
                // No need to serialize the rest of the day's writers.
                if ($position === 3) {
                    $db->query('SELECT RELEASE_LOCK(?)', end($locks))->fetchAll();
                    array_pop($locks);
                }
            }
            // Start the snapshot only after the previous writer committed.
            $db->begin();
            if (!$pdo->inTransaction()) return $failed;
            $stmt = $db->query('SELECT 1 FROM attendance WHERE member_srl = ? AND regdate LIKE ? LIMIT 1',
                $id, $day . '%');
            if (!$stmt) return $failed;
            $duplicate = $stmt->fetchColumn() !== false;
            $stmt->closeCursor();
            if ($duplicate) return new BaseObject(-1, 'attend_already_checked');
            $result = $write($position);
            if (!$result || !$result->toBool()) return $result ?: $failed;
            if ($db->getTransactionLevel() !== 1 || !$pdo->inTransaction()) return $failed;
            $db->commit();
            return $db->getError()->toBool() && !$pdo->inTransaction() ? $result : $failed;
        } catch (Throwable $e) {
            error_log('Attendance write failed: ' . get_class($e));
            return $failed;
        } finally {
            try {
                while ($db->getTransactionLevel() > 0) $db->rollback();
                if ($pdo->inTransaction()) $pdo->rollBack();
            } finally {
                self::$active = false;
                foreach (array_reverse($locks) as $key) {
                    $db->query('SELECT RELEASE_LOCK(?)', $key)->fetchAll();
                }
            }
        }
    }
}
