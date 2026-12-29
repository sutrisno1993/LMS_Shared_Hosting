<?php

namespace App\Console\Commands;

use App\Models\Student;
use App\Models\StudentDailyAttendance;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ImportSiAbsenCommand extends Command
{
    protected $signature = 'lms:import-siabsen
        {file : Path berkas dump SQL SI-Absensi (relatif terhadap storage/app/imports atau path absolut)}
        {--branch= : Nama cabang (jakarta / bekasi). Default dari LMS_BRANCH atau nama file}
        {--dry-run : Simulasi tanpa menulis ke database LMS}
        {--force : Timpa record yang sudah dikunci walas (is_locked_walas)}';

    protected $description = 'Import riwayat absensi & keterlambatan dari dump SQL SI-Absensi ke student_daily_attendances LMS dengan laporan unmatched CSV.';

    public function handle(): int
    {
        $fileArg = (string) $this->argument('file');
        $filePath = $this->resolveFilePath($fileArg);

        if (! $filePath || ! is_file($filePath)) {
            $this->error("Berkas SQL tidak ditemukan: {$fileArg}");
            return self::FAILURE;
        }

        $branch = $this->resolveBranch($filePath);
        $dryRun = (bool) $this->option('dry-run');
        $force  = (bool) $this->option('force');

        $this->info('=====================================================');
        $this->info('  IMPORT RIWAYAT SI-ABSENSI -> LMS');
        $this->info('=====================================================');
        $this->line('Berkas  : ' . $filePath);
        $this->line('Cabang  : ' . strtoupper($branch));
        $this->line('Mode    : ' . ($dryRun ? 'DRY-RUN (Simulasi, tidak menulis ke DB)' : 'LIVE IMPORT'));

        $sql = file_get_contents($filePath);
        if ($sql === false || trim($sql) === '') {
            $this->error('Berkas SQL kosong atau gagal dibaca.');
            return self::FAILURE;
        }

        // 1. Ekstrak tabel master & transaksi dari dump SQL SI-Absensi
        $kelasRows       = $this->parseTableInserts($sql, 'kelas');
        $siswaRows       = $this->parseTableInserts($sql, 'siswa');
        $absensiRows     = $this->parseTableInserts($sql, 'absensi');
        $terlambatRows   = $this->parseTableInserts($sql, 'keterlambatan_siswa');

        $this->line("Terbaca dari SQL -> Kelas: " . count($kelasRows) . ", Siswa: " . count($siswaRows) . ", Absensi: " . count($absensiRows) . ", Terlambat: " . count($terlambatRows));

        // 2. Peta kelas_id -> nama_kelas
        $kelasMap = [];
        foreach ($kelasRows as $k) {
            $kId = (int) ($k['id'] ?? 0);
            if ($kId > 0) {
                $kelasMap[$kId] = trim((string) ($k['nama_kelas'] ?? ''));
            }
        }

        // 3. Bangun indeks pencocokan siswa LMS (tanpa global scope active agar siswa mutasi juga bisa cocok)
        $lmsStudents = Student::withoutGlobalScope('active')->with('clas:id_kelas,nama_kelas')->get();
        $byNis  = [];
        $byNisn = [];
        $byNameClass = [];

        foreach ($lmsStudents as $st) {
            $nis = trim((string) ($st->nis ?? ''));
            if ($nis !== '') {
                $byNis[$nis] = $st;
            }
            $nisn = trim((string) ($st->nisn ?? ''));
            if ($nisn !== '') {
                $byNisn[$nisn] = $st;
            }
            $keyNC = mb_strtolower(trim((string) $st->nama_siswa)) . '|' . mb_strtolower(trim((string) ($st->clas?->nama_kelas ?? '')));
            $byNameClass[$keyNC] = $st;
        }

        // 4. Cocokkan tiap siswa SI-Absensi ke siswa LMS: nis -> nisn -> nama_siswa + nama_kelas
        $siabsenToLms = []; // [siabsen_siswa_id => Student]
        $matchedBy = ['nis' => 0, 'nisn' => 0, 'nama_kelas' => 0];
        $unmatchedStudents = [];

        foreach ($siswaRows as $s) {
            $sId       = (int) ($s['id'] ?? 0);
            $nis       = trim((string) ($s['nis'] ?? ''));
            $nisn      = trim((string) ($s['nisn'] ?? ''));
            $namaSiswa = trim((string) ($s['nama_siswa'] ?? ''));
            $namaKelas = $kelasMap[(int) ($s['kelas_id'] ?? 0)] ?? '';

            if ($sId <= 0) {
                continue;
            }

            $found = null;
            if ($nis !== '' && isset($byNis[$nis])) {
                $found = $byNis[$nis];
                $matchedBy['nis']++;
            } elseif ($nisn !== '' && isset($byNisn[$nisn])) {
                $found = $byNisn[$nisn];
                $matchedBy['nisn']++;
            } else {
                $keyNC = mb_strtolower($namaSiswa) . '|' . mb_strtolower($namaKelas);
                if ($namaSiswa !== '' && $namaKelas !== '' && isset($byNameClass[$keyNC])) {
                    $found = $byNameClass[$keyNC];
                    $matchedBy['nama_kelas']++;
                }
            }

            if ($found) {
                $siabsenToLms[$sId] = $found;
            } else {
                $unmatchedStudents[$sId] = [
                    'siabsen_id' => $sId,
                    'nis'        => $nis,
                    'nisn'       => $nisn,
                    'nama_siswa' => $namaSiswa,
                    'nama_kelas' => $namaKelas,
                    'status'     => (string) ($s['status'] ?? ''),
                ];
            }
        }

        $totalMatched = count($siabsenToLms);
        $totalUnmatched = count($unmatchedStudents);
        $this->info("Pencocokan Siswa -> Cocok: {$totalMatched} (NIS: {$matchedBy['nis']}, NISN: {$matchedBy['nisn']}, Nama+Kelas: {$matchedBy['nama_kelas']}) | Tidak Cocok: {$totalUnmatched}");

        // 5. Tulis laporan unmatched_<cabang>.csv
        $csvPath = $this->writeUnmatchedCsv($branch, $unmatchedStudents);
        if ($totalUnmatched > 0) {
            $this->warn("Laporan siswa tidak cocok disimpan di: {$csvPath}");
        } else {
            $this->info("Semua siswa cocok 100%! (File CSV kosong tetap dibuat di: {$csvPath})");
        }

        // 6. Proses Absensi Harian
        $absensiImported = 0;
        $absensiSkippedLocked = 0;
        $absensiSkippedUnmatched = 0;

        foreach ($absensiRows as $a) {
            $sId = (int) ($a['siswa_id'] ?? 0);
            if (! isset($siabsenToLms[$sId])) {
                $absensiSkippedUnmatched++;
                continue;
            }

            $student = $siabsenToLms[$sId];
            $tanggal = substr(trim((string) ($a['tanggal'] ?? '')), 0, 10);
            if ($tanggal === '') {
                continue;
            }

            [$statusLms, $defaultKet] = $this->mapStatus((string) ($a['status'] ?? 'H'));
            $ket = trim((string) ($a['keterangan'] ?? '')) ?: $defaultKet;

            if ($dryRun) {
                $absensiImported++;
                continue;
            }

            $existing = StudentDailyAttendance::query()
                ->where('id_siswa', $student->id_siswa)
                ->where('tanggal', $tanggal)
                ->first();

            if ($existing && $existing->is_locked_walas && ! $force) {
                $absensiSkippedLocked++;
                continue;
            }

            StudentDailyAttendance::updateOrCreate(
                [
                    'id_siswa' => $student->id_siswa,
                    'tanggal'  => $tanggal,
                ],
                [
                    'id_kelas'         => $student->id_kelas,
                    'status'           => $statusLms,
                    'keterangan'       => $ket,
                    'recorded_by_role' => 'WALI_KELAS',
                    'is_locked_walas'  => $existing?->is_locked_walas ?? false,
                ]
            );
            $absensiImported++;
        }

        // 7. Proses Keterlambatan Siswa
        $lateImported = 0;
        $lateSkippedUnmatched = 0;

        foreach ($terlambatRows as $t) {
            $sId = (int) ($t['siswa_id'] ?? 0);
            if (! isset($siabsenToLms[$sId])) {
                $lateSkippedUnmatched++;
                continue;
            }

            $student = $siabsenToLms[$sId];
            $tanggal = substr(trim((string) ($t['tanggal'] ?? '')), 0, 10);
            if ($tanggal === '') {
                continue;
            }

            $waktuDatang = trim((string) ($t['jam_masuk'] ?? $t['waktu_datang'] ?? '')) ?: null;
            if ($waktuDatang && preg_match('/^\d{2}:\d{2}$/', $waktuDatang)) {
                $waktuDatang .= ':00';
            }
            $alasan = trim((string) ($t['alasan'] ?? $t['keterangan'] ?? '')) ?: null;

            if ($dryRun) {
                $lateImported++;
                continue;
            }

            $existing = StudentDailyAttendance::query()
                ->where('id_siswa', $student->id_siswa)
                ->where('tanggal', $tanggal)
                ->first();

            if ($existing) {
                $existing->update([
                    'is_terlambat' => true,
                    'waktu_datang' => $waktuDatang ?? $existing->waktu_datang,
                    'keterangan'   => $alasan ?? $existing->keterangan,
                ]);
            } else {
                StudentDailyAttendance::create([
                    'id_siswa'         => $student->id_siswa,
                    'id_kelas'         => $student->id_kelas,
                    'tanggal'          => $tanggal,
                    'status'           => 'HADIR',
                    'is_terlambat'     => true,
                    'waktu_datang'     => $waktuDatang,
                    'keterangan'       => $alasan,
                    'recorded_by_role' => 'PIKET',
                    'is_locked_walas'  => false,
                ]);
            }
            $lateImported++;
        }

        $this->newLine();
        $this->table(
            ['Metrik', 'Jumlah'],
            [
                ['Absensi Diproses' . ($dryRun ? ' (Simulasi)' : ''), $absensiImported],
                ['Absensi Dilewati (Terkunci Walas)', $absensiSkippedLocked],
                ['Absensi Dilewati (Siswa Tidak Cocok)', $absensiSkippedUnmatched],
                ['Keterlambatan Diproses' . ($dryRun ? ' (Simulasi)' : ''), $lateImported],
                ['Keterlambatan Dilewati (Siswa Tidak Cocok)', $lateSkippedUnmatched],
            ]
        );

        return self::SUCCESS;
    }

    private function resolveFilePath(string $fileArg): ?string
    {
        if (is_file($fileArg)) {
            return $fileArg;
        }
        $inImports = storage_path('app/imports/' . ltrim($fileArg, '/\\'));
        if (is_file($inImports)) {
            return $inImports;
        }
        return null;
    }

    private function resolveBranch(string $filePath): string
    {
        $opt = trim((string) ($this->option('branch') ?? ''));
        if ($opt !== '') {
            return strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', $opt));
        }
        $cfg = config('services.sitab.branch');
        if (! empty($cfg)) {
            return strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $cfg));
        }
        $base = strtolower(pathinfo($filePath, PATHINFO_FILENAME));
        if (str_contains($base, 'jakarta')) {
            return 'jakarta';
        }
        if (str_contains($base, 'bekasi')) {
            return 'bekasi';
        }
        return 'default';
    }

    private function writeUnmatchedCsv(string $branch, array $unmatchedStudents): string
    {
        $dir = storage_path('app/imports');
        if (! File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        $csvPath = $dir . DIRECTORY_SEPARATOR . "unmatched_{$branch}.csv";
        $fp = fopen($csvPath, 'w');
        fputcsv($fp, ['siabsen_id', 'nis', 'nisn', 'nama_siswa', 'nama_kelas', 'status']);
        foreach ($unmatchedStudents as $row) {
            fputcsv($fp, [
                $row['siabsen_id'],
                $row['nis'],
                $row['nisn'],
                $row['nama_siswa'],
                $row['nama_kelas'],
                $row['status'],
            ]);
        }
        fclose($fp);

        return $csvPath;
    }

    private function mapStatus(string $raw): array
    {
        return match (strtoupper(trim($raw))) {
            'H', 'HADIR' => ['HADIR', null],
            'S', 'SAKIT' => ['SAKIT', null],
            'I', 'IZIN'  => ['IZIN', null],
            'A', 'ALPA'  => ['ALPA', null],
            'P', 'PKL'   => ['IZIN', 'PKL'],
            default      => ['HADIR', null],
        };
    }

    /**
     * Parser ringan & akurat untuk statement INSERT INTO `table` (`col1`, ...) VALUES (...), (...);
     */
    private function parseTableInserts(string $sql, string $tableName): array
    {
        $rows = [];
        $pattern = '/INSERT\s+(?:IGNORE\s+)?INTO\s+`?' . preg_quote($tableName, '/') . '`?\s*\(([^)]+)\)\s*VALUES\s*(.+?);/is';

        if (! preg_match_all($pattern, $sql, $matches, PREG_SET_ORDER)) {
            return [];
        }

        foreach ($matches as $m) {
            $columns = array_map(static fn($c) => trim($c, " \t\n\r`'\""), explode(',', $m[1]));
            $tuples  = $this->splitSqlTuples($m[2]);

            foreach ($tuples as $tupleStr) {
                $values = $this->parseSqlTupleValues($tupleStr);
                if (count($values) === count($columns)) {
                    $rows[] = array_combine($columns, $values);
                }
            }
        }

        return $rows;
    }

    private function splitSqlTuples(string $valuesBlock): array
    {
        $tuples = [];
        $len = strlen($valuesBlock);
        $inQuote = false;
        $depth = 0;
        $start = null;

        for ($i = 0; $i < $len; $i++) {
            $ch = $valuesBlock[$i];

            if ($inQuote) {
                if ($ch === '\\') {
                    $i++; // skip escaped char
                } elseif ($ch === "'") {
                    if ($i + 1 < $len && $valuesBlock[$i + 1] === "'") {
                        $i++; // SQL doubled quote ''
                    } else {
                        $inQuote = false;
                    }
                }
                continue;
            }

            if ($ch === "'") {
                $inQuote = true;
            } elseif ($ch === '(') {
                if ($depth === 0) {
                    $start = $i + 1;
                }
                $depth++;
            } elseif ($ch === ')') {
                $depth--;
                if ($depth === 0 && $start !== null) {
                    $tuples[] = substr($valuesBlock, $start, $i - $start);
                    $start = null;
                }
            }
        }

        return $tuples;
    }

    private function parseSqlTupleValues(string $tuple): array
    {
        $values = [];
        $len = strlen($tuple);
        $inQuote = false;
        $buf = '';
        $wasQuoted = false;

        for ($i = 0; $i < $len; $i++) {
            $ch = $tuple[$i];

            if ($inQuote) {
                if ($ch === '\\' && $i + 1 < $len) {
                    $next = $tuple[$i + 1];
                    $buf .= match ($next) {
                        'n' => "\n",
                        'r' => "\r",
                        't' => "\t",
                        default => $next,
                    };
                    $i++;
                } elseif ($ch === "'") {
                    if ($i + 1 < $len && $tuple[$i + 1] === "'") {
                        $buf .= "'";
                        $i++;
                    } else {
                        $inQuote = false;
                    }
                } else {
                    $buf .= $ch;
                }
                continue;
            }

            if ($ch === "'") {
                $inQuote = true;
                $wasQuoted = true;
            } elseif ($ch === ',') {
                $values[] = $this->finalizeSqlValue($buf, $wasQuoted);
                $buf = '';
                $wasQuoted = false;
            } else {
                $buf .= $ch;
            }
        }

        $values[] = $this->finalizeSqlValue($buf, $wasQuoted);
        return $values;
    }

    private function finalizeSqlValue(string $buf, bool $wasQuoted): ?string
    {
        if ($wasQuoted) {
            return $buf;
        }
        $trimmed = trim($buf);
        if (strtoupper($trimmed) === 'NULL') {
            return null;
        }
        return $trimmed;
    }
}
