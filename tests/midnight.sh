#!/usr/bin/env bash
# Run from the fork root. Supply the Rhymix root as argument 1.
set -eu
: "${1:?Rhymix root required}"
root=$(realpath "$1")
test -f "$root/common/autoload.php"
phpbin=$(command -v "${PHP_BIN:-php}")
umask 077
src=$PWD
d=$(mktemp -d /tmp/attbench.XXXXXXXX)
dir=$d
mkdir "$dir/tests"
cp "$src"/{AttendanceWriteGuard.php,attendance.controller.php} "$dir/"
cp "$src/tests/midnight.php" "$dir/tests/"
cd "$dir"
export BENCH_SOCKET=$d/db.sock
mariadb-install-db --no-defaults --auth-root-authentication-method=normal --datadir="$d/data" > "$d/init.log" 2>&1 || { tail "$d/init.log"; exit 1; }
/usr/sbin/mariadbd --no-defaults --datadir="$d/data" --socket="$BENCH_SOCKET" --skip-networking --pid-file="$d/pid" --innodb-buffer-pool-size=32M --performance-schema=OFF > "$d/log" 2>&1 &
pid=$!
trap 'kill "$pid" 2>/dev/null || true;wait "$pid" || true; echo "Stopped temporary database in $d"' EXIT
for i in {1..50};do test -S "$BENCH_SOCKET" && break;sleep .1;done
test -S "$BENCH_SOCKET" || { tail "$d/log";exit 1; }
mariadb --no-defaults --socket="$BENCH_SOCKET" -uroot -e 'CREATE DATABASE attendance_bench; USE attendance_bench;CREATE TABLE test_attendance(member_srl BIGINT,regdate CHAR(14),greetings VARCHAR(40),today_point INT,KEY(member_srl),KEY(regdate)) ENGINE=InnoDB;CREATE TABLE test_awards(member_srl BIGINT,points INT) ENGINE=InnoDB;'
p=$phpbin
$p -l AttendanceWriteGuard.php
cp AttendanceWriteGuard.php tests/
for v in fork;do
f=midnight-$v.php
if [ "$v" = fork ];then f=attendance.controller.php;fi
$p -l "$f"
sed -e '1c<?php namespace AttendanceBench; use stdClass; use AttendanceWriteGuard;' -e 's/self::addTotalDataUpdate/static::addTotalDataUpdate/' "$f" > tests/candidate-controller.php
(cd "$root" && $p "$dir/tests/midnight.php" "$v") > "$d/$v.log" 2>&1 || { head -12 "$d/$v.log";tail -3 "$d/$v.log";exit 1; }
head -10 "$d/$v.log"; if grep -Eq 'Exception|Warning|Fatal' "$d/$v.log";then exit 2;fi
done
echo TEST_COMPLETE
