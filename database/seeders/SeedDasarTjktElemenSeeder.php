<?php

namespace Database\Seeders;

use App\Models\Assignment;
use App\Models\ClassSubject;
use App\Models\CpMaterial;
use App\Models\CurriculumCp;
use App\Models\LearningObjective;
use App\Models\Subject;
use App\Models\Teacher;
use App\Services\CpTpLearningService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SeedDasarTjktElemenSeeder extends Seeder
{
    public function run(): void
    {
        $subject = Subject::where('nama_mapel', 'Dasar-Dasar TJKT (X)')
            ->orWhere('id_mapel', 146)
            ->first();

        if (!$subject) {
            return;
        }

        $ownerGuruId = ClassSubject::where('id_mapel', $subject->id_mapel)
            ->whereNotNull('id_guru_mutlak')
            ->value('id_guru_mutlak')
            ?: Teacher::value('id_guru');

        if (!$ownerGuruId) {
            return;
        }

        $cpService = app(CpTpLearningService::class);

        DB::transaction(function () use ($subject, $ownerGuruId, $cpService) {
            // 1. Set CP Umum Fase E pada mapel Dasar-Dasar TJKT (X)
            $subject->update([
                'cp_fase_umum' => 'Pada akhir Fase E, peserta didik mampu memahami wawasan dunia kerja bidang Teknik Jaringan Komputer dan Telekomunikasi (TJKT), proses bisnis, perkembangan teknologi, K3LH, serta dasar-dasar pengalamatan dan media jaringan.',
            ]);

            // 2. Bersihkan CP lama dari pecahan sub-mapel jika belum ada tugas aktif
            $oldCpIds = CurriculumCp::where('id_mapel', $subject->id_mapel)->pluck('id_cp');
            if ($oldCpIds->isNotEmpty()) {
                $oldTpIds = LearningObjective::whereIn('id_cp', $oldCpIds)->pluck('id_tp');
                $hasTasks = Assignment::whereIn('id_tp', $oldTpIds)->exists();
                if (!$hasTasks) {
                    LearningObjective::whereIn('id_tp', $oldTpIds)->delete();
                    CurriculumCp::whereIn('id_cp', $oldCpIds)->delete();
                }
            }

            $elemenTitle = 'Wawasan Dunia Kerja Bidang Teknik Jaringan Komputer dan Telekomunikasi';
            $elemenDesc = 'Menganalisis jenis-jenis profesi, proses bisnis, budaya mutu, pelayanan pelanggan serta peluang usaha untuk membangun personal branding, vision dan passion dengan didukung pemahaman perkembangan teknologi pada perangkat teknik jaringan komputer dan telekomunikasi.';

            $semesters = [
                'GANJIL' => [
                    'TP-1.1' => 'Mengidentifikasi jenis-jenis profesi dan bidang pekerjaan pada Teknik Jaringan Komputer dan Telekomunikasi (TJKT) sesuai dengan kompetensi dan kebutuhan dunia kerja.',
                    'TP-1.2' => 'Menjelaskan konsep job-profile dan technopreneur serta karakteristik kompetensi yang dibutuhkan dalam bidang Teknik Jaringan Komputer dan Telekomunikasi.',
                    'TP-1.3' => 'Menganalisis peluang usaha dan potensi kewirausahaan di bidang jaringan komputer dan telekomunikasi berdasarkan perkembangan kebutuhan masyarakat dan dunia industri.',
                    'TP-1.4' => 'Menjelaskan tahapan dan karakteristik proses bisnis pada bidang Teknik Jaringan Komputer dan Telekomunikasi, mulai dari perencanaan, pelaksanaan, hingga evaluasi layanan.',
                    'TP-1.5' => 'Menerapkan prinsip-prinsip pelayanan pelanggan yang baik dalam kegiatan pekerjaan di bidang jaringan komputer dan telekomunikasi dengan memperhatikan komunikasi, etika, dan kepuasan pelanggan.',
                ],
                'GENAP' => [
                    'TP-1.6' => 'Mengidentifikasi dan menjelaskan perkembangan teknologi jaringan komputer dan telekomunikasi, meliputi 3G, 4G, 5G, VSAT, Microwave Link, Fiber Optik, IPv6, Data Center, IoT, Cloud Computing, dan Keamanan Jaringan.',
                    'TP-1.7' => 'Membandingkan karakteristik, fungsi, kelebihan, dan kekurangan berbagai teknologi jaringan komputer dan telekomunikasi sesuai dengan kebutuhan penggunaannya.',
                    'TP-1.8' => 'Menganalisis penerapan teknologi jaringan komputer dan telekomunikasi dalam kehidupan sehari-hari, dunia kerja, dan dunia industri.',
                    'TP-1.9' => 'Menunjukkan sikap profesional, disiplin, bertanggung jawab, komunikatif, dan mampu bekerja sama dalam melaksanakan aktivitas pekerjaan di bidang Teknik Jaringan Komputer dan Telekomunikasi.',
                ],
            ];

            foreach ($semesters as $semester => $tps) {
                $cp = CurriculumCp::updateOrCreate(
                    [
                        'id_mapel' => $subject->id_mapel,
                        'academic_year' => '2026/2027',
                        'semester' => $semester,
                        'kode_cp' => 'EL-1',
                    ],
                    [
                        'id_guru' => $ownerGuruId,
                        'fase' => 'E',
                        'elemen' => $elemenTitle,
                        'judul_cp' => $elemenTitle,
                        'deskripsi_cp' => $elemenDesc,
                        'urutan' => 1,
                        'status' => 'AKTIF',
                        'is_global' => true,
                        'updated_by' => $ownerGuruId,
                    ]
                );

                $order = 1;
                foreach ($tps as $kodeTp => $descTp) {
                    $tp = LearningObjective::updateOrCreate(
                        [
                            'id_cp' => $cp->id_cp,
                            'kode_tp' => $kodeTp,
                        ],
                        [
                            'id_guru' => $ownerGuruId,
                            'id_mapel' => $subject->id_mapel,
                            'academic_year' => '2026/2027',
                            'semester' => $semester,
                            'deskripsi_tp' => $descTp,
                            'batas_kktp' => 75,
                            'target_penilaian_sumatif' => 1,
                            'urutan' => $order++,
                            'status_tp' => 'AKTIF',
                            'is_global' => true,
                            'updated_by' => $ownerGuruId,
                        ]
                    );

                    if ($tp->slots()->count() === 0) {
                        $cpService->syncSlotsForTp($tp, 1, [[
                            'judul' => 'Tugas 1',
                            'fungsi_asesmen' => 'SUMATIF',
                            'jenis_kegiatan' => 'TUGAS',
                            'bentuk_bukti' => 'UPLOAD_FILE',
                            'wajib_urut' => true,
                        ]]);
                    }
                }
            }

            // 3. Isi Materi Pembelajaran (cp_materials) sesuai kolom Materi pada tabel (Ganjil & Genap)
            $materialsBySemester = [
                'GANJIL' => [
                    [
                        'judul' => 'Profesi (Job Profile) di Bidang Jaringan Komputer dan Telekomunikasi',
                        'ringkasan' => "a. Profesi\nb. Sertifikasi Profesi",
                    ],
                    [
                        'judul' => 'Kewirausahaan, Technopreneurship, dan Peluang Usaha di Bidang Teknik Jaringan Komputer dan Telekomunikasi',
                        'ringkasan' => "a. Kewirausahaan\nb. Technopreneurship\nc. Peluang Usaha\nd. Vision dan Passion",
                    ],
                    [
                        'judul' => 'Proses Bisnis',
                        'ringkasan' => "a. Proses Bisnis Secara Umum\nb. Proses Bisnis di Bidang Teknik Jaringan Komputer dan Telekomunikasi",
                    ],
                    [
                        'judul' => 'Pelayanan Pelanggan',
                        'ringkasan' => 'Prinsip pelayanan pelanggan, komunikasi, etika, dan kepuasan pelanggan di bidang TJKT.',
                    ],
                    [
                        'judul' => 'Perkembangan Teknologi Media Komunikasi Jaringan Komputer dan Telekomunikasi',
                        'ringkasan' => "a. Media Nirkabel 3G/4G/5G\nb. Media Nirkabel VSAT\nc. Media Nirkabel Microwave Link\nd. Media Kabel Fiber Optik",
                    ],
                ],
                'GENAP' => [
                    [
                        'judul' => 'Perkembangan Teknologi Pengalamatan pada Jaringan Komputer dan Telekomunikasi',
                        'ringkasan' => "a. Format Pengalamatan IPv4\nb. Format Pengalamatan IPv6\nc. Model Pengalamatan IPv6\nd. IPv6 Link Local Address\ne. Penerapan IPv6",
                    ],
                    [
                        'judul' => 'Perkembangan Teknologi Perangkat Keras dalam Sebuah Data Center',
                        'ringkasan' => 'Arsitektur dan perangkat keras utama dalam sebuah Data Center modern.',
                    ],
                    [
                        'judul' => 'Perkembangan Teknologi Layanan pada Jaringan Komputer dan Telekomunikasi',
                        'ringkasan' => "a. Layanan IoT (Internet of Things)\nb. Layanan Cloud Computing",
                    ],
                    [
                        'judul' => 'Perkembangan Teknologi Keamanan Jaringan Komputer dan Telekomunikasi',
                        'ringkasan' => 'Konsep, ancaman, dan teknologi keamanan jaringan komputer dan telekomunikasi.',
                    ],
                ],
            ];

            foreach ($materialsBySemester as $semester => $items) {
                $cp = CurriculumCp::where('id_mapel', $subject->id_mapel)
                    ->where('academic_year', '2026/2027')
                    ->where('semester', $semester)
                    ->where('kode_cp', 'EL-1')
                    ->first();

                if (!$cp) {
                    continue;
                }

                foreach ($items as $idx => $mat) {
                    CpMaterial::updateOrCreate(
                        [
                            'id_cp' => $cp->id_cp,
                            'judul_materi' => $mat['judul'],
                        ],
                        [
                            'id_guru' => null,
                            'ringkasan' => $mat['ringkasan'],
                            'urutan' => $idx + 1,
                        ]
                    );
                }
            }
        });
    }
}
