<template>
  <Head title="Dashboard Admin Kurikulum" />

  <AppLayout
    title="Dashboard Kurikulum"
    :subtitle="`${tanggal_hari_ini} — Shift Pagi & Siang Aktif`"
    :navigation="navigation"
  >
    <template #topbar-actions>
      <button class="px-3 py-2 text-xs font-semibold rounded-lg border border-slate-200 text-slate-600 hover:text-slate-900 hover:bg-slate-100 transition-colors">
        📥 Ekspor
      </button>
      <button class="px-3 py-2 text-xs font-semibold rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white transition-colors">
        + Konfigurasi
      </button>
    </template>

    <!-- STAT CARDS -->
    <div class="grid grid-cols-4 gap-4 mb-7">
      <div v-for="stat in dashboardStats" :key="stat.label"
           class="relative overflow-hidden rounded-2xl border border-slate-200 p-5 hover:-translate-y-1 transition-transform cursor-default"
           :style="`background: var(--card);`">
        <div class="absolute top-0 right-0 w-24 h-24 rounded-full -translate-y-1/2 translate-x-1/2 opacity-10"
             :style="`background: ${stat.color}`"></div>
        <div class="text-[11px] font-semibold text-slate-500 uppercase tracking-wide">{{ stat.label }}</div>
        <div class="text-4xl font-black mt-2 mb-1 tracking-tighter" :style="`color: ${stat.color}`">{{ stat.value }}</div>
        <div class="text-xs text-slate-600">{{ stat.delta }}</div>
        <div class="absolute top-5 right-5 text-2xl opacity-60">{{ stat.icon }}</div>
      </div>
    </div>

    <!-- RINGKASAN PROGRES GIAPAPP SEKOLAH -->
    <div
      v-if="giapSummary"
      class="rounded-2xl border border-slate-200 p-4 sm:p-5 mb-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4"
      style="background: var(--card)"
    >
      <div class="space-y-1">
        <div class="flex items-center gap-2">
          <span class="px-2.5 py-0.5 rounded-full bg-indigo-500/15 text-indigo-600 text-xs font-bold">GiapApp</span>
          <h3 class="text-sm sm:text-base font-bold text-slate-900">Monitoring Progres Latihan Literasi &amp; Numerasi Siswa</h3>
        </div>
        <p class="text-sm text-slate-600 tabular-nums">
          <strong class="text-slate-900">{{ giapSummary.siswa_aktif }}</strong> dari {{ giapSummary.total_siswa }} siswa sudah berlatih
          ({{ giapSummary.total_siswa > 0 ? Math.round((giapSummary.siswa_aktif / giapSummary.total_siswa) * 100) : 0 }}%)
          • <strong class="text-indigo-600">{{ giapSummary.total_sesi }}</strong> sesi selesai
          • <strong class="text-emerald-600">{{ giapSummary.total_lulus }}</strong> lulus
          • Rata-rata skor <strong class="text-slate-900">{{ giapSummary.rata_skor }}</strong>
        </p>
      </div>
      <Link
        href="/admin/perkembangan-giapapp"
        class="min-h-[44px] px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-bold inline-flex items-center justify-center gap-2 shrink-0 transition-colors"
      >
        <span>Buka Dashboard Progres GiapApp</span>
      </Link>
    </div>

    <!-- PANDUAN LANGKAH PENGISIAN DATA MASTER (STEP 1-6) -->
    <div v-if="masterSetupChecklist && masterSetupChecklist.length > 0" class="rounded-2xl border border-slate-200 p-4 mb-5" style="background: var(--card)">
      <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
        <div>
          <div class="text-xs font-black text-slate-900">🧭 Panduan Urutan Pengisian Data Master</div>
          <div class="text-[11px] text-slate-600">Ikuti urutan langkah berikut agar relasi Mapel, Guru (Honorer/Struktural), Kelas, dan Jadwal tidak bentrok.</div>
        </div>
        <span class="text-[11px] font-bold text-emerald-500">
          {{ masterSetupChecklist.filter(s => s.done).length }}/{{ masterSetupChecklist.length }} Langkah Terisi
        </span>
      </div>
      <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2.5">
        <Link
          v-for="item in masterSetupChecklist"
          :key="item.step"
          :href="item.href"
          class="p-2.5 rounded-xl border transition-colors flex flex-col justify-between gap-1"
          :class="item.done ? 'border-emerald-500/30 bg-emerald-500/5 hover:bg-emerald-500/10' : 'border-amber-500/30 bg-amber-500/5 hover:bg-amber-500/10'"
        >
          <div class="flex items-center justify-between text-[10px] font-black">
            <span class="text-slate-500">STEP {{ item.step }}</span>
            <span :class="item.done ? 'text-emerald-500' : 'text-amber-500'">{{ item.done ? '✓' : '⏳' }}</span>
          </div>
          <div class="text-[11px] font-bold text-slate-900 leading-tight">{{ item.label }}</div>
          <div class="text-[10px] text-slate-600 font-mono">{{ item.count }} data</div>
        </Link>
      </div>
    </div>

    <!-- MONITORING PERANGKAT PEMBELAJARAN KOSONG (0 CP/TP) + JUMP LANGSUNG -->
    <div v-if="subjectMonitoring && subjectMonitoring.length > 0" class="rounded-2xl border border-slate-200 p-4 mb-5" style="background: var(--card)">
      <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
        <div>
          <div class="text-xs font-black text-slate-900 flex items-center gap-2">
            <span>📋 Monitoring Perangkat Pembelajaran Kosong ({{ academicYear }} • {{ activeSemester }})</span>
            <span
              class="px-2 py-0.5 rounded-full text-[10px] font-black border"
              :class="emptySubjectCount > 0 ? 'bg-rose-500/15 text-rose-500 border-rose-500/30' : 'bg-emerald-500/15 text-emerald-500 border-emerald-500/30'"
            >
              {{ emptySubjectCount }} / {{ subjectMonitoring.length }} Mapel Kosong (0 CP)
            </span>
          </div>
          <div class="text-[11px] text-slate-600">Mapel, kelas/grade, dan guru pengajar yang belum mengupload perencanaan CP–TP. Klik <strong>Isi Perangkat</strong> untuk langsung melompat ke mapel terkait.</div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <select v-model="monTingkat" class="bg-slate-100 border border-slate-200 rounded-xl px-2.5 py-1.5 text-xs text-slate-900">
            <option value="">Semua Grade</option>
            <option value="X">Grade X</option>
            <option value="XI">Grade XI</option>
            <option value="XII">Grade XII</option>
          </select>
          <input
            v-model="monQuery"
            type="text"
            placeholder="🔍 Cari mapel / kelas / guru..."
            class="bg-slate-100 border border-slate-200 rounded-xl px-3 py-1.5 text-xs text-slate-900 w-48"
          />
        </div>
      </div>

      <div v-if="filteredEmptyMonitoring.length === 0" class="text-xs text-emerald-600 font-semibold py-3 text-center bg-emerald-500/5 rounded-xl border border-emerald-500/20">
        ✅ Semua mapel pada filter ini sudah memiliki perangkat CP–TP.
      </div>
      <div v-else class="overflow-x-auto max-h-72 overflow-y-auto rounded-xl border border-slate-200">
        <table class="w-full text-left border-collapse">
          <thead class="bg-slate-100 sticky top-0">
            <tr class="border-b border-slate-200 text-[10px] font-bold uppercase text-slate-500">
              <th class="px-3 py-2.5">Grade</th>
              <th class="px-3 py-2.5">Mata Pelajaran</th>
              <th class="px-3 py-2.5">Kelas yang Memakai</th>
              <th class="px-3 py-2.5">Guru Pengajar</th>
              <th class="px-3 py-2.5 text-right">Aksi Cepat</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-200 text-xs">
            <tr v-for="m in filteredEmptyMonitoring" :key="m.id_mapel" class="hover:bg-slate-50">
              <td class="px-3 py-2.5 font-bold text-slate-700">{{ m.tingkat }}</td>
              <td class="px-3 py-2.5">
                <div class="font-bold text-slate-900">{{ m.nama_mapel }}</div>
                <div class="text-[10px] text-rose-500 font-semibold">0 CP • 0 TP</div>
              </td>
              <td class="px-3 py-2.5">
                <div v-if="m.classes && m.classes.length" class="flex flex-wrap gap-1">
                  <span v-for="c in m.classes" :key="c.id_kelas" class="px-1.5 py-0.5 rounded bg-slate-100 border border-slate-200 text-[10px] font-semibold text-slate-700">
                    {{ c.nama_kelas }}
                  </span>
                </div>
                <span v-else class="text-[11px] text-slate-400 italic">Belum ada kelas</span>
              </td>
              <td class="px-3 py-2.5">
                <div v-if="m.teachers && m.teachers.length" class="space-y-0.5">
                  <div v-for="t in m.teachers" :key="t.id_guru" class="flex items-center gap-1.5">
                    <span class="font-semibold text-slate-800">{{ t.nama_guru }}</span>
                    <a
                      v-if="t.no_wa"
                      :href="buildMonWaUrl(t, m)"
                      target="_blank"
                      class="px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-700 text-[10px] font-bold hover:bg-emerald-500/25"
                    >
                      WA
                    </a>
                  </div>
                </div>
                <span v-else class="text-[11px] text-slate-400 italic">Belum ada guru</span>
              </td>
              <td class="px-3 py-2.5 text-right whitespace-nowrap">
                <Link
                  :href="`/admin/perangkat-pembelajaran?id_mapel=${m.id_mapel}`"
                  class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-[11px] font-bold bg-indigo-600 hover:bg-indigo-500 text-white"
                >
                  Isi Perangkat →
                </Link>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- NOTIFIKASI APPROVAL IZIN/SAKIT GURU & KUESIONER AKTIF -->
    <div
      v-if="pendingTeacherLeavesCount > 0 || (activeQuestionnaires && activeQuestionnaires.length > 0)"
      class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-5"
    >
      <div
        v-if="pendingTeacherLeavesCount > 0"
        class="rounded-2xl border border-rose-500/40 p-4 flex items-center justify-between gap-3"
        style="background: var(--card)"
      >
        <div>
          <div class="text-xs font-black text-rose-500">🏥 {{ pendingTeacherLeavesCount }} Pengajuan Sakit / Izin Guru Menunggu ACC</div>
          <p class="text-[11px] text-slate-600 mt-0.5">Periksa foto bukti dan setujui agar sesi KBM guru tidak tercatat Alfa.</p>
        </div>
        <Link
          href="/admin/izin-guru?status=PENDING"
          class="px-3.5 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold whitespace-nowrap shrink-0"
        >
          Tinjau ACC →
        </Link>
      </div>

      <div
        v-if="activeQuestionnaires && activeQuestionnaires.length > 0"
        class="rounded-2xl border border-indigo-500/40 p-4 flex items-center justify-between gap-3"
        style="background: var(--card)"
      >
        <div>
          <div class="text-xs font-black text-indigo-500">⭐ {{ activeQuestionnaires.length }} Kuesioner Kinerja Sedang Aktif</div>
          <p class="text-[11px] text-slate-600 mt-0.5 truncate">
            {{ activeQuestionnaires.map(q => q.judul).join(', ') }}
          </p>
        </div>
        <Link
          href="/admin/kuesioner"
          class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold whitespace-nowrap shrink-0"
        >
          Lihat Kuesioner →
        </Link>
      </div>
    </div>

    <!-- AUDIT ABSENSI HARIAN KELEWAT (RINGKASAN CEPAT) -->
    <div
      v-if="missedAttendanceSummary"
      class="rounded-2xl border p-4 mb-6 flex flex-col lg:flex-row lg:items-center justify-between gap-4"
      :class="(missedAttendanceSummary.today_info?.is_effective_school_day && missedAttendanceSummary.today_info?.missing_count > 0) ? 'border-amber-500/40' : 'border-slate-200'"
      style="background: var(--card)"
    >
      <div class="space-y-1.5">
        <div class="flex flex-wrap items-center gap-2">
          <span class="text-sm font-black text-slate-900">🕵️ Audit Absensi Harian Kelas</span>
          <span
            v-if="missedAttendanceSummary.today_info?.is_effective_school_day && missedAttendanceSummary.today_info?.missing_count > 0"
            class="px-2.5 py-0.5 rounded-full bg-rose-600 text-white text-[11px] font-bold"
          >
            {{ missedAttendanceSummary.today_info.missing_count }} Kelas Belum Isi Hari Ini
          </span>
          <span
            v-else-if="missedAttendanceSummary.today_info?.is_effective_school_day"
            class="px-2.5 py-0.5 rounded-full bg-emerald-600 text-white text-[11px] font-bold"
          >
            ✓ Semua Kelas Sudah Isi Hari Ini
          </span>
          <span v-else class="px-2.5 py-0.5 rounded-full bg-slate-100 border border-slate-200 text-[11px] font-bold text-slate-700">
            {{ missedAttendanceSummary.today_info?.holiday_name || 'Hari Non-Efektif' }}
          </span>
          <span class="text-[11px] text-slate-600">
            • Bulan ini: <strong class="text-amber-500">{{ missedAttendanceSummary.monthly_summary?.total_missed_instances || 0 }}</strong> kejadian kelewat pada
            <strong class="text-slate-900">{{ missedAttendanceSummary.monthly_summary?.classes_with_missed || 0 }}</strong> kelas
          </span>
        </div>

        <div
          v-if="missedAttendanceSummary.today_info?.is_effective_school_day && missedAttendanceSummary.today_info?.missing_classes?.length"
          class="flex flex-wrap items-center gap-1.5 pt-0.5"
        >
          <span class="text-[11px] text-slate-600">Belum isi hari ini:</span>
          <span
            v-for="cls in missedAttendanceSummary.today_info.missing_classes.slice(0, 6)"
            :key="'dash-miss-' + cls.id_kelas"
            class="px-2 py-0.5 rounded-md bg-rose-500/15 border border-rose-500/30 text-[11px] font-bold text-rose-500"
          >
            {{ cls.nama_kelas }}
          </span>
          <span
            v-if="missedAttendanceSummary.today_info.missing_classes.length > 6"
            class="text-[11px] font-semibold text-slate-600"
          >
            +{{ missedAttendanceSummary.today_info.missing_classes.length - 6 }} kelas lainnya
          </span>
        </div>
      </div>

      <Link
        href="/admin/laporan-kehadiran?tab=KELEWAT"
        class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold whitespace-nowrap text-center shrink-0"
      >
        Lihat Audit Lengkap →
      </Link>
    </div>

    <!-- MAIN GRID -->
    <div class="grid grid-cols-3 gap-5 mb-5">

      <!-- MONITORING TABLE -->
      <div class="col-span-2 rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
        <div class="flex items-center justify-between px-5 py-4 border-b border-slate-200">
          <div>
            <div class="font-bold text-sm">Monitoring KBM Real-Time</div>
            <div class="text-xs text-slate-500">Status sesi aktif hari ini: {{ tanggal_hari_ini }}</div>
          </div>
          <div class="flex items-center gap-3">
            <button
              v-if="isSimpleMode"
              @click="showInvalModal = true"
              class="flex items-center gap-2 bg-amber-500 hover:bg-amber-400 px-3.5 py-1.5 rounded-lg text-xs font-black text-black transition-all shadow-lg shadow-amber-500/20"
            >
              <span>🔄</span> Buka Sesi Inval
            </button>
            <button @click="showCctvModal = true" class="flex items-center gap-2 bg-indigo-600 hover:bg-indigo-500 border border-indigo-500 px-4 py-1.5 rounded-lg text-xs font-bold text-white transition-all hover:scale-105 shadow-lg shadow-indigo-500/20">
              <span>🎥</span> CCTV Kelas
            </button>
            <div class="flex items-center gap-1.5 bg-green-500/10 border border-green-500/20 px-3 py-1.5 rounded-full text-xs font-semibold text-green-400">
              <span class="w-1.5 h-1.5 rounded-full bg-green-400 animate-pulse"></span>
              Auto-refresh
            </div>
          </div>
        </div>
        <table class="w-full">
          <thead>
            <tr class="bg-slate-100">
              <th class="text-left px-4 py-3 text-[10px] font-semibold text-slate-600 uppercase tracking-wider border-b border-slate-200">{{ isSimpleMode ? 'Durasi' : 'Jam Ke-' }}</th>
              <th class="text-left px-4 py-3 text-[10px] font-semibold text-slate-600 uppercase tracking-wider border-b border-slate-200">Waktu</th>
              <th class="text-left px-4 py-3 text-[10px] font-semibold text-slate-600 uppercase tracking-wider border-b border-slate-200">Kelas</th>
              <th class="text-left px-4 py-3 text-[10px] font-semibold text-slate-600 uppercase tracking-wider border-b border-slate-200">Mapel</th>
              <th class="text-left px-4 py-3 text-[10px] font-semibold text-slate-600 uppercase tracking-wider border-b border-slate-200">Guru</th>
              <th class="text-left px-4 py-3 text-[10px] font-semibold text-slate-600 uppercase tracking-wider border-b border-slate-200">Status</th>
              <th class="text-left px-4 py-3 text-[10px] font-semibold text-slate-600 uppercase tracking-wider border-b border-slate-200">Jam Masuk</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="live_kbm.length === 0">
              <td colspan="7" class="px-4 py-8 text-center text-slate-500 text-sm">
                Belum ada sesi KBM yang digenerate untuk hari ini.
              </td>
            </tr>
            <tr v-for="row in live_kbm" :key="row.id"
                class="border-b border-slate-200 hover:bg-slate-100 transition-colors">
              <td class="px-4 py-3 text-sm font-mono text-slate-600">{{ row.jam_ke }}</td>
              <td class="px-4 py-3 text-sm font-mono text-indigo-400/80">{{ row.waktu }}</td>
              <td class="px-4 py-3 text-sm font-semibold">{{ row.kelas }}</td>
              <td class="px-4 py-3 text-sm text-slate-600">{{ row.mapel }}</td>
              <td class="px-4 py-3 text-sm">{{ row.guru }}</td>
              <td class="px-4 py-3">
                <span :class="statusBadge(row.status)">
                  <span class="w-1.5 h-1.5 rounded-full inline-block mr-1" :style="`background: currentColor`"></span>
                  {{ row.status }}
                </span>
              </td>
              <td class="px-4 py-3 text-sm font-mono text-slate-600">{{ row.scan_masuk }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- CHART CARD -->
      <div class="rounded-2xl border border-slate-200 p-5" style="background: var(--card)">
        <div class="flex items-center justify-between mb-1">
          <div class="font-bold text-sm">Rekap Guru Minggu Ini</div>
          <button class="text-[11px] text-indigo-400 hover:text-indigo-300">Per Bulan →</button>
        </div>
        <div class="text-xs text-slate-500 mb-4">7 Hari Terakhir</div>

        <!-- Bar chart -->
        <div class="flex items-end gap-2 h-36">
          <div v-for="day in chartDays" :key="day.label" class="flex-1 flex flex-col items-center gap-1">
            <div class="w-full flex items-end gap-0.5 justify-center" style="height:112px">
              <div class="w-2 rounded-t" :style="`height:${day.hadir}%;background:#22C55E`"></div>
              <div class="w-2 rounded-t" :style="`height:${day.terlambat}%;background:#F59E0B`"></div>
              <div class="w-2 rounded-t" :style="`height:${day.alpa}%;background:#EF4444`"></div>
            </div>
            <div class="text-[10px] text-slate-600">{{ day.label }}</div>
          </div>
        </div>

        <div class="flex gap-4 mt-3">
          <div class="flex items-center gap-1.5 text-[11px] text-slate-600"><div class="w-2 h-2 rounded-sm bg-green-500"></div>Hadir</div>
          <div class="flex items-center gap-1.5 text-[11px] text-slate-600"><div class="w-2 h-2 rounded-sm bg-yellow-500"></div>Lambat</div>
          <div class="flex items-center gap-1.5 text-[11px] text-slate-600"><div class="w-2 h-2 rounded-sm bg-red-500"></div>Alpa</div>
        </div>

        <!-- Progress bars -->
        <div class="mt-5 border-t border-slate-200 pt-4 space-y-3">
          <div v-for="p in progressBars" :key="p.label">
            <div class="flex justify-between text-xs mb-1">
              <span class="text-slate-600">{{ p.label }}</span>
              <span class="font-semibold" :style="`color:${p.color}`">{{ p.pct }}%</span>
            </div>
            <div class="h-1.5 rounded-full bg-slate-100">
              <div class="h-1.5 rounded-full transition-all" :style="`width:${p.pct}%;background:${p.color}`"></div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- MONITORING KUALITAS KBM & ASESMEN (TP & NILAI KOSONG) -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5 mb-7">
      
      <!-- Kolom 1: Belum Buat Pemetaan TP -->
      <div class="rounded-2xl border border-slate-200 overflow-hidden flex flex-col" style="background: var(--card)">
        <div class="px-5 py-4 border-b border-slate-200 bg-amber-500/5">
          <div class="flex items-center justify-between">
            <div>
              <div class="font-bold text-sm text-slate-900 flex items-center gap-1.5">
                <span>⚠️</span> Mengajar Tanpa Pemetaan Materi
              </div>
              <div class="text-[11px] text-slate-500 mt-0.5">Sudah dijadwalkan mengajar tapi belum mendaftarkan Tujuan Pembelajaran (TP)</div>
            </div>
            <span class="px-2 py-0.5 rounded text-[10px] font-black bg-amber-500/10 text-amber-400 border border-amber-500/20 animate-pulse">
              {{ no_tp_mapping.length }} Guru
            </span>
          </div>
        </div>
        <div class="flex-1 overflow-y-auto max-h-80 divide-y divide-slate-200">
          <div v-for="g in no_tp_mapping" :key="g.nama_guru + '_' + g.nama_kelas" class="p-4 flex items-center justify-between hover:bg-slate-100 transition-colors">
            <div class="min-w-0 pr-4">
              <div class="text-sm font-bold text-slate-900 truncate">{{ g.nama_guru }}</div>
              <div class="text-[11px] text-slate-600 mt-0.5">Kelas {{ g.nama_kelas }} · Mapel: {{ g.nama_mapel }}</div>
            </div>
            <a v-if="g.no_wa"
               :href="`https://wa.me/${g.no_wa}?text=Halo%20Bapak/Ibu%20${encodeURIComponent(g.nama_guru)},%20mohon%20segera%20mengisi%20Pemetaan%20Materi%20(Tujuan%20Pembelajaran/TP)%20untuk%20mata%20pelajaran%20${encodeURIComponent(g.nama_mapel)}%20di%20kelas%20${encodeURIComponent(g.nama_kelas)}%20pada%20sistem%20LMS%2011%20Maret.%20Terima%20kasih.`"
               target="_blank"
               class="px-2.5 py-1.5 bg-emerald-600/10 hover:bg-emerald-600 hover:text-slate-900 text-emerald-400 border border-emerald-500/20 rounded-lg text-[10px] font-bold transition-all flex items-center gap-1 text-center shrink-0">
              💬 Tegur (WA)
            </a>
          </div>
          <div v-if="no_tp_mapping.length === 0" class="py-12 text-center text-xs text-slate-500">
            🎉 Semua pengajar telah membuat pemetaan materi (TP).
          </div>
        </div>
      </div>

      <!-- Kolom 2: Belum Asesmen (Nilai Kosong) -->
      <div class="rounded-2xl border border-slate-200 overflow-hidden flex flex-col" style="background: var(--card)">
        <div class="px-5 py-4 border-b border-slate-200 bg-red-500/5">
          <div class="flex items-center justify-between">
            <div>
              <div class="font-bold text-sm text-slate-900 flex items-center gap-1.5">
                <span>📊</span> Materi Ada, Nilai Masih Kosong
              </div>
              <div class="text-[11px] text-slate-500 mt-0.5">Sudah memetakan TP materi tapi belum pernah menginput nilai siswa / asesmen</div>
            </div>
            <span class="px-2 py-0.5 rounded text-[10px] font-black bg-red-500/10 text-red-400 border border-red-500/20 animate-pulse">
              {{ empty_grades.length }} TP
            </span>
          </div>
        </div>
        <div class="flex-1 overflow-y-auto max-h-80 divide-y divide-slate-200">
          <div v-for="t in empty_grades" :key="t.nama_guru + '_' + t.deskripsi_tp" class="p-4 flex items-center justify-between hover:bg-slate-100 transition-colors">
            <div class="min-w-0 pr-4 flex-1">
              <div class="text-sm font-bold text-slate-900 truncate">{{ t.nama_guru }}</div>
              <div class="text-[11px] text-slate-600 mt-0.5">Mapel: {{ t.nama_mapel }} · Kelas: {{ t.nama_kelas }}</div>
              <div class="text-[10px] text-rose-400/80 truncate mt-1 bg-red-500/5 border border-red-500/10 px-2 py-1 rounded inline-block w-full">
                📖 TP: {{ t.deskripsi_tp }}
              </div>
            </div>
            <a v-if="t.no_wa"
               :href="`https://wa.me/${t.no_wa}?text=Halo%20Bapak/Ibu%20${encodeURIComponent(t.nama_guru)},%20kami%20melihat%20materi%20${encodeURIComponent(t.deskripsi_tp)}%20sudah%20dibuatkan%20pemetaannya,%20tetapi%20nilai%20asesmen%20siswa%20masih%20kosong.%20Mohon%20segera%20melaksanakan%20asesmen%20atau%20menginput%20nilai%20pada%20sistem%20LMS%2011%20Maret.%20Terima%20kasih.`"
               target="_blank"
               class="px-2.5 py-1.5 bg-emerald-600/10 hover:bg-emerald-600 hover:text-slate-900 text-emerald-400 border border-emerald-500/20 rounded-lg text-[10px] font-bold transition-all flex items-center gap-1 text-center shrink-0">
              💬 Tegur (WA)
            </a>
          </div>
          <div v-if="empty_grades.length === 0" class="py-12 text-center text-xs text-slate-500">
            🎉 Semua TP yang dipetakan sudah memiliki nilai asesmen.
          </div>
        </div>
      </div>

    </div>

    <!-- MONITORING KLAIM ELEMEN / CP GURU PRODUKTIF -->
    <div v-if="missing_productive_cp_claims.length > 0" class="rounded-2xl border border-amber-500/30 overflow-hidden mb-7" style="background: var(--card)">
      <div class="px-5 py-4 border-b border-slate-200 bg-amber-500/10 flex flex-wrap items-center justify-between gap-2">
        <div>
          <div class="font-bold text-sm text-slate-900 flex items-center gap-1.5">
            <span>🧩</span> Guru Produktif Belum Mengambil Elemen / CP ({{ activeSemester }})
          </div>
          <div class="text-[11px] text-slate-600 mt-0.5">
            Guru sudah ditugaskan mengajar mapel produktif di kelas aktif, namun belum memilih Elemen/CP pada semester berjalan.
          </div>
        </div>
        <span class="px-2.5 py-1 rounded-md text-xs font-bold bg-amber-500/15 text-amber-700 border border-amber-500/30 tabular-nums">
          {{ missing_productive_cp_claims.length }} Penugasan
        </span>
      </div>
      <div class="overflow-x-auto max-h-80 overflow-y-auto divide-y divide-slate-200">
        <div
          v-for="item in missing_productive_cp_claims"
          :key="`${item.id_guru}-${item.id_kelas}-${item.id_mapel}`"
          class="px-5 py-3.5 flex flex-wrap items-center justify-between gap-3 hover:bg-slate-100 transition-colors"
        >
          <div class="min-w-0">
            <div class="text-sm font-bold text-slate-900">
              {{ item.nama_guru }}
              <span class="ml-1.5 px-2 py-0.5 rounded text-[10px] font-semibold bg-amber-500/15 text-amber-700 border border-amber-500/20">
                {{
                  item.status_reason === 'BELUM_ADA_CP_MASTER'
                    ? 'Master CP Semester Kosong'
                    : item.status_reason === 'SEMUA_CP_SUDAH_DIKLAIM_TIM'
                      ? 'Semua CP Sudah Diambil Tim'
                      : `Belum Ambil CP (${item.unclaimed_cp_count} tersedia)`
                }}
              </span>
            </div>
            <div class="text-xs text-slate-600 mt-0.5">
              Kelas <strong>{{ item.nama_kelas }}</strong> • Mapel: {{ item.nama_mapel }}
            </div>
          </div>
          <div class="flex items-center gap-2 shrink-0">
            <a
              v-if="item.no_wa"
              :href="`https://wa.me/${String(item.no_wa).replace(/[^0-9]/g, '').replace(/^0/, '62')}?text=${encodeURIComponent(`Assalamu'alaikum Bapak/Ibu ${item.nama_guru}, mohon segera mengambil/memilih Elemen CP untuk mapel produktif ${item.nama_mapel} di kelas ${item.nama_kelas} (${activeSemester}) pada LMS SMK 11 Maret. Terima kasih.`)}`"
              target="_blank"
              class="px-3 py-1.5 bg-emerald-600/10 hover:bg-emerald-600 hover:text-white text-emerald-700 border border-emerald-500/20 rounded-lg text-xs font-bold transition-all"
            >
              💬 Ingatkan (WA)
            </a>
          </div>
        </div>
      </div>
    </div>

    <!-- PERFORMA TABLE -->
    <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
      <div class="flex items-center justify-between px-5 py-4 border-b border-slate-200">
        <div>
          <div class="font-bold text-sm">Performa Kehadiran Guru — Diurutkan Terendah</div>
          <div class="text-xs text-slate-500">Kumulatif Tahun Pelajaran 2026/2027</div>
        </div>
        <button class="px-3 py-1.5 text-xs font-semibold rounded-lg border border-slate-200 text-slate-600 hover:text-slate-900 hover:bg-slate-100 transition-colors">
          📥 Export Excel
        </button>
      </div>
      <table class="w-full">
        <thead>
          <tr class="bg-slate-100 border-b border-slate-200">
            <th class="text-left px-4 py-3 text-[10px] font-semibold text-slate-600 uppercase tracking-wider">#</th>
            <th class="text-left px-4 py-3 text-[10px] font-semibold text-slate-600 uppercase tracking-wider">Nama Guru</th>
            <th class="text-left px-4 py-3 text-[10px] font-semibold text-slate-600 uppercase tracking-wider">Total Sesi</th>
            <th class="text-left px-4 py-3 text-[10px] font-semibold text-slate-600 uppercase tracking-wider">Hadir</th>
            <th class="text-left px-4 py-3 text-[10px] font-semibold text-slate-600 uppercase tracking-wider">Terlambat</th>
            <th class="text-left px-4 py-3 text-[10px] font-semibold text-slate-600 uppercase tracking-wider">Alpa</th>
            <th class="text-left px-4 py-3 text-[10px] font-semibold text-slate-600 uppercase tracking-wider">% Kehadiran</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(g, i) in guruPerforma" :key="g.nama"
              class="border-b border-slate-200 hover:bg-slate-100 transition-colors">
            <td class="px-4 py-3 text-sm text-slate-600">{{ i + 1 }}</td>
            <td class="px-4 py-3 text-sm font-semibold">{{ g.nama }}</td>
            <td class="px-4 py-3 text-sm text-slate-600">{{ g.total }}</td>
            <td class="px-4 py-3 text-sm text-green-400 font-semibold">{{ g.hadir }}</td>
            <td class="px-4 py-3 text-sm text-yellow-400 font-semibold">{{ g.terlambat }}</td>
            <td class="px-4 py-3 text-sm text-red-400 font-semibold">{{ g.alpa }}</td>
            <td class="px-4 py-3">
              <div class="flex items-center gap-2">
                <div class="w-20 h-1.5 rounded-full bg-slate-100">
                  <div class="h-1.5 rounded-full" :style="`width:${g.pct}%;background:${g.pct >= 90 ? '#22C55E' : g.pct >= 80 ? '#F59E0B' : '#EF4444'}`"></div>
                </div>
                <span class="text-xs font-bold" :style="`color:${g.pct >= 90 ? '#22C55E' : g.pct >= 80 ? '#F59E0B' : '#EF4444'}`">{{ g.pct }}%</span>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- CCTV MODAL -->
    <div v-if="showCctvModal" class="fixed inset-0 z-[100] bg-[#f8fafc]/90 backdrop-blur-lg flex flex-col">
      <!-- Header -->
      <div class="flex items-center justify-between px-8 py-5 border-b border-slate-200 bg-[#ffffff]">
        <div class="flex items-center gap-4">
          <div class="w-12 h-12 rounded-xl bg-red-500/20 text-red-500 flex items-center justify-center text-2xl border border-red-500/30">
            <span class="animate-pulse">🎥</span>
          </div>
          <div>
            <h2 class="text-xl font-black text-slate-900 uppercase tracking-wider">CCTV Kelas Virtual</h2>
            <p class="text-sm text-slate-600">Pemantauan Real-Time Kondisi Kelas</p>
          </div>
        </div>
        <button @click="showCctvModal = false" class="w-10 h-10 rounded-full bg-slate-100 hover:bg-slate-100 flex items-center justify-center text-xl border border-slate-200 transition-colors">
          ✕
        </button>
      </div>
      
      <!-- Grid -->
      <div class="flex-1 overflow-y-auto p-8">
        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 gap-5">
          <div v-for="cls in currentClassesStatus" :key="cls.id_kelas"
               @click="selectedClassDetail = cls"
               class="relative rounded-2xl border p-5 cursor-pointer hover:scale-[1.02] transition-transform overflow-hidden shadow-xl"
               :class="cls.statusColor">
               <div class="text-3xl absolute top-4 right-4 opacity-30">{{ cls.icon }}</div>
               <div class="text-2xl font-black text-slate-900 mb-1 drop-shadow-md">{{ cls.nama_kelas }}</div>
               <div class="text-xs font-bold px-2 py-1 bg-black/30 rounded inline-block text-slate-900 mb-3 shadow-inner">{{ cls.statusText }}</div>
               
               <div v-if="cls.details" class="mt-2 space-y-1 bg-black/20 p-3 rounded-lg border border-slate-200">
                 <div class="text-[10px] text-slate-700 uppercase font-bold tracking-wider mb-1">{{ cls.details.mapel }}</div>
                 <div class="text-xs text-slate-900 font-semibold truncate">{{ cls.details.guru }}</div>
               </div>

                <!-- CCTV Live Feed Visual Representation -->
                <div class="mt-2.5">
                  <!-- Real CCTV Configured -->
                  <template v-if="cls.cctv_type && cls.cctv_type !== 'NONE' && cls.cctv_url">
                    <div class="relative w-full h-28 rounded-xl overflow-hidden border border-slate-200 bg-black shadow-inner">
                      <iframe 
                        v-if="cls.cctv_type === 'IFRAME'" 
                        :src="cls.cctv_url" 
                        class="w-full h-full border-0" 
                        allow="autoplay; encrypted-media; fullscreen"
                        allowfullscreen
                      ></iframe>
                      <video 
                        v-else-if="cls.cctv_type === 'STREAM'"
                        :ref="el => setVideoRef(el, cls)"
                        autoplay 
                        muted 
                        playsinline
                        class="w-full h-full object-cover"
                      ></video>
                      
                      <!-- Overlay transparent to handle clicks and show Live indicator -->
                      <div class="absolute inset-0 z-10 bg-transparent flex flex-col justify-between p-2 pointer-events-none">
                        <div class="flex items-center gap-1 self-start px-1.5 py-0.5 rounded bg-black/60 text-[7px] font-black text-red-500 uppercase tracking-widest border border-red-500/20">
                          <span class="w-1 h-1 rounded-full bg-red-500 animate-pulse"></span>
                          <span>LIVE</span>
                        </div>
                        <div class="text-[8px] text-slate-900/80 font-mono font-bold self-start bg-black/40 px-1 rounded">
                          🎥 CCTV
                        </div>
                      </div>
                    </div>
                  </template>
                  
                  <!-- Fallback to Selfie (simulated CCTV) -->
                  <template v-else>
                    <div v-if="cls.details && cls.details.foto_selfie" class="relative w-full h-36 rounded-xl overflow-hidden border border-slate-200 bg-slate-950 group/cctv shadow-inner">
                      <img :src="cls.details.foto_selfie" class="w-full h-full object-contain grayscale-[20%] group-hover/cctv:grayscale-0 transition-all duration-300" />
                      <div class="absolute inset-0 bg-gradient-to-t from-black/75 to-transparent"></div>
                      <!-- Live Camera HUD -->
                      <div class="absolute top-2 left-2 flex items-center gap-1 px-1.5 py-0.5 rounded bg-black/60 text-[7px] font-black text-red-500 uppercase tracking-widest border border-red-500/20">
                        <span class="w-1 h-1 rounded-full bg-red-500 animate-pulse"></span>
                        <span>LIVE (SELFIE)</span>
                      </div>
                      <div class="absolute bottom-2 left-2 text-[8px] text-slate-900/80 font-mono font-bold">
                        🔴 REC
                      </div>
                      <div v-if="cls.details.latitude" class="absolute bottom-2 right-2 text-[7px] text-emerald-400 font-mono bg-black/50 px-1 rounded">
                        GPS OK
                      </div>
                    </div>
                    <div v-else-if="cls.details" class="relative w-full h-28 rounded-xl overflow-hidden border border-slate-200 bg-slate-950/60 flex flex-col items-center justify-center text-slate-600 font-mono select-none">
                      <div class="text-lg mb-0.5 opacity-40">🎥</div>
                      <div class="text-[8px] uppercase tracking-widest font-black opacity-55">No Camera Feed</div>
                      <div class="text-[6px] mt-0.5 opacity-30 font-semibold">CCTV / Selfie Belum Ada</div>
                    </div>
                  </template>
                </div>

               <!-- WhatsApp Button on Card if Empty / Late / Alpa -->
               <div v-if="cls.details && (cls.statusText === 'Kosong / Belum Masuk' || cls.statusText === 'Guru Alpa / Kosong' || cls.statusText === 'Guru Terlambat') && cls.details.no_wa" class="mt-3">
                 <a 
                   :href="getWaLinkForTeacher(cls)"
                   target="_blank"
                   @click.stop
                   class="w-full py-1.5 bg-emerald-600 hover:bg-emerald-500 text-white rounded-lg text-[10px] font-bold transition-all shadow-md flex items-center justify-center gap-1 border border-emerald-500/20"
                 >
                   <span>💬</span> Panggil Guru (WA)
                 </a>
               </div>
          </div>
        </div>
      </div>
    </div>

    <!-- DETAIL MODAL -->
    <div v-if="selectedClassDetail" class="fixed inset-0 z-[110] bg-black/60 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-[#f1f5f9] rounded-2xl border border-slate-200 w-full max-w-md overflow-hidden shadow-2xl relative">
        <div class="px-6 py-4 border-b border-slate-200 flex justify-between items-center" :class="selectedClassDetail.statusColor">
          <h3 class="text-lg font-black text-slate-900">Detail {{ selectedClassDetail.nama_kelas }}</h3>
          <button @click="selectedClassDetail = null" class="text-slate-900/50 hover:text-slate-900 transition-colors">✕</button>
        </div>
        <div class="p-6 space-y-4">
          <div class="flex justify-between items-center pb-4 border-b border-slate-200">
            <span class="text-sm text-slate-600">Status Saat Ini:</span>
            <span class="px-3 py-1 rounded-full text-xs font-bold bg-slate-100 text-slate-900">{{ selectedClassDetail.statusText }}</span>
          </div>
          
          <!-- CCTV Live Feed in Detail Modal (Real CCTV) -->
          <div v-if="selectedClassDetail.cctv_type && selectedClassDetail.cctv_type !== 'NONE' && selectedClassDetail.cctv_url" class="space-y-2 mb-4">
            <div class="text-[10px] text-slate-500 uppercase font-bold tracking-widest flex items-center justify-between">
              <span>🎥 LIVE CCTV STREAM</span>
              <span v-if="selectedClassDetail.cctv_verification_code" class="text-[9px] text-slate-600 font-mono font-normal">
                Code: {{ selectedClassDetail.cctv_verification_code }}
              </span>
            </div>
            <div class="relative w-full h-52 rounded-xl overflow-hidden border border-slate-200 bg-black">
              <iframe 
                v-if="selectedClassDetail.cctv_type === 'IFRAME'" 
                :src="selectedClassDetail.cctv_url" 
                class="w-full h-full border-0" 
                allow="autoplay; encrypted-media; fullscreen" 
                allowfullscreen
              ></iframe>
              <video 
                v-else-if="selectedClassDetail.cctv_type === 'STREAM'"
                :ref="el => initializeHlsPlayer(el, selectedClassDetail.cctv_url)"
                autoplay 
                controls
                muted 
                playsinline
                class="w-full h-full object-cover"
              ></video>
            </div>
          </div>

          <template v-if="selectedClassDetail.details">
            <div>
              <div class="text-xs text-slate-500 mb-1 uppercase font-bold tracking-widest">Mata Pelajaran</div>
              <div class="text-sm font-semibold text-slate-900">{{ selectedClassDetail.details.mapel }}</div>
            </div>
            <div>
              <div class="text-xs text-slate-500 mb-1 uppercase font-bold tracking-widest">Guru Pengajar</div>
              <div class="text-sm font-semibold text-slate-900">{{ selectedClassDetail.details.guru }}</div>
            </div>
            <div class="grid grid-cols-2 gap-4">
              <div>
                <div class="text-xs text-slate-500 mb-1 uppercase font-bold tracking-widest">Jam Ke</div>
                <div class="text-sm font-semibold text-slate-900 font-mono">{{ selectedClassDetail.details.jam_ke }}</div>
              </div>
              <div>
                <div class="text-xs text-slate-500 mb-1 uppercase font-bold tracking-widest">Waktu Masuk</div>
                <div class="text-sm font-semibold text-slate-900 font-mono">{{ selectedClassDetail.details.scan }}</div>
              </div>
            </div>
            <div class="bg-indigo-500/10 border border-indigo-500/20 p-4 rounded-xl mt-2">
              <div class="text-xs text-indigo-400 mb-2 uppercase font-bold tracking-widest">Materi Pembahasan</div>
              <p class="text-sm text-slate-900 italic">
                {{ selectedClassDetail.details.materi || 'Guru belum mengisi jurnal materi.' }}
              </p>
            </div>

            <!-- Selfie & Location details in Detail Modal -->
            <div v-if="selectedClassDetail.details.foto_selfie" class="space-y-2 mt-3 pt-3 border-t border-slate-200">
              <div class="text-[10px] text-slate-500 uppercase font-bold tracking-widest">Foto Presensi / Selfie KBM</div>
              <div class="relative w-full h-64 rounded-xl overflow-hidden border border-slate-200 bg-slate-950">
                <img :src="selectedClassDetail.details.foto_selfie" class="w-full h-full object-contain" />
                <div class="absolute top-2 left-2 px-1.5 py-0.5 rounded bg-black/60 text-[7px] font-black text-red-500 uppercase tracking-widest flex items-center gap-1 border border-red-500/20">
                  <span class="w-1 h-1 rounded-full bg-red-500 animate-pulse"></span>
                  <span>CCTV CAMERA</span>
                </div>
              </div>
              <div v-if="selectedClassDetail.details.latitude && selectedClassDetail.details.longitude" class="text-[9px] text-slate-600 flex items-center gap-1 font-mono">
                <span>📍 Koordinat:</span>
                <a :href="`https://www.google.com/maps?q=${selectedClassDetail.details.latitude},${selectedClassDetail.details.longitude}`" target="_blank" class="text-indigo-400 hover:text-indigo-300 font-bold hover:underline transition-colors">
                  {{ selectedClassDetail.details.latitude }}, {{ selectedClassDetail.details.longitude }} (Buka Google Maps)
                </a>
              </div>
            </div>
          </template>
          <template v-else>
            <div class="text-center py-8 text-slate-500">
              <span class="text-4xl block mb-3 opacity-50">{{ selectedClassDetail.icon }}</span>
              <p>Tidak ada rincian sesi KBM yang tersedia.</p>
            </div>
          </template>
        </div>
        <div class="p-4 border-t border-slate-200 bg-black/20 flex justify-end gap-2">
           <a 
             v-if="selectedClassDetail.details && (selectedClassDetail.statusText === 'Kosong / Belum Masuk' || selectedClassDetail.statusText === 'Guru Alpa / Kosong' || selectedClassDetail.statusText === 'Guru Terlambat') && selectedClassDetail.details.no_wa"
             :href="getWaLinkForTeacher(selectedClassDetail)"
             target="_blank"
             class="px-4 py-2 bg-emerald-600 hover:bg-emerald-500 rounded-lg text-xs font-bold text-white transition-colors flex items-center gap-1.5"
           >
             <span>💬</span> Hubungi Guru via WA
           </a>
           <button @click="selectedClassDetail = null" class="px-4 py-2 bg-slate-700 hover:bg-slate-600 rounded-lg text-xs font-bold text-slate-900 transition-colors">Tutup</button>
        </div>
      </div>
    </div>

    <!-- MODAL BUKA SESI GURU PENGGANTI (INVAL - MODE SEDERHANA) -->
    <div v-if="showInvalModal" class="fixed inset-0 z-[100] bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-[#f1f5f9] border border-slate-200 rounded-2xl w-full max-w-md overflow-hidden shadow-2xl">
        <div class="px-6 py-4 border-b border-slate-200 bg-amber-500/20 flex items-center justify-between">
          <h3 class="font-black text-base text-slate-900">🔄 Buka Sesi Guru Pengganti (Inval)</h3>
          <button @click="showInvalModal = false" class="text-slate-600 hover:text-slate-900 text-xl font-bold">×</button>
        </div>

        <form @submit.prevent="submitInval" class="p-6 space-y-4">
          <p class="text-xs text-slate-700">
            Buka sesi mengajar hari ini untuk menggantikan Guru Utama yang berhalangan. Jam mengajar otomatis tercatat atas nama Guru Pengganti.
          </p>

          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Pilih Kelas &amp; Mata Pelajaran *</label>
            <select
              v-model="invalForm.id_class_subject"
              required
              class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs text-slate-900 outline-none focus:border-amber-500"
            >
              <option value="" disabled>-- Pilih Kelas &amp; Mapel --</option>
              <option v-for="cs in (classSubjectsForInval || [])" :key="cs.id_class_subject" :value="cs.id_class_subject">
                {{ cs.label }} — Utama: {{ cs.guru_utama }}
              </option>
            </select>
          </div>

          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Guru Pengganti *</label>
            <select
              v-model="invalForm.id_guru_pengganti"
              required
              class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs text-slate-900 outline-none focus:border-amber-500"
            >
              <option value="" disabled>-- Pilih Guru Pengganti --</option>
              <option v-for="t in (teachersForInval || [])" :key="t.id_guru" :value="t.id_guru">
                {{ t.nama_guru }} (Kode: {{ t.kode_guru }})
              </option>
            </select>
          </div>

          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Catatan (Opsional)</label>
            <input
              v-model="invalForm.materi_log"
              type="text"
              placeholder="Contoh: Menggantikan guru utama sakit/izin"
              class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs text-slate-900 outline-none focus:border-amber-500"
            />
          </div>

          <div class="pt-3 border-t border-slate-200 flex justify-end gap-2">
            <button type="button" @click="showInvalModal = false" class="px-4 py-2 bg-slate-100 hover:bg-slate-100 rounded-xl text-xs font-bold text-slate-700">Batal</button>
            <button type="submit" :disabled="invalForm.processing" class="px-5 py-2 bg-amber-500 hover:bg-amber-400 rounded-xl text-xs font-black text-black disabled:opacity-50">
              {{ invalForm.processing ? 'Membuka...' : '🚀 Buka Sesi Pengganti' }}
            </button>
          </div>
        </form>
      </div>
    </div>

  </AppLayout>
</template>

<script setup>
import { computed, ref, onMounted, onUnmounted } from 'vue';
import { Head, Link, usePage, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
  stats: Object,
  live_kbm: Array,
  tanggal_hari_ini: String,
  chartDays: Array,
  progressBars: Array,
  guruPerforma: Array,
  classes: Array,
  no_tp_mapping: Array,
  empty_grades: Array,
  missing_productive_cp_claims: { type: Array, default: () => [] },
  operationMode: String,
  classSubjectsForInval: Array,
  teachersForInval: Array,
  missedAttendanceSummary: Object,
  pendingTeacherLeavesCount: { type: Number, default: 0 },
  activeQuestionnaires: { type: Array, default: () => [] },
  masterSetupChecklist: { type: Array, default: () => [] },
  subjectMonitoring: { type: Array, default: () => [] },
  academicYear: { type: String, default: '2026/2027' },
  activeSemester: { type: String, default: 'GANJIL' },
  giapSummary: { type: Object, default: null },
});

const monTingkat = ref('');
const monQuery = ref('');
const emptySubjectCount = computed(() => (props.subjectMonitoring || []).filter((m) => m.is_empty).length);
const filteredEmptyMonitoring = computed(() => {
  const q = monQuery.value.trim().toLowerCase();
  return (props.subjectMonitoring || []).filter((m) => {
    if (!m.is_empty) return false;
    if (monTingkat.value && m.tingkat !== monTingkat.value) return false;
    if (q) {
      const hitMapel = m.nama_mapel?.toLowerCase().includes(q);
      const hitKelas = (m.classes || []).some((c) => c.nama_kelas?.toLowerCase().includes(q));
      const hitGuru = (m.teachers || []).some((t) => t.nama_guru?.toLowerCase().includes(q));
      if (!hitMapel && !hitKelas && !hitGuru) return false;
    }
    return true;
  });
});
const buildMonWaUrl = (teacher, mapel) => {
  let phone = String(teacher.no_wa || '').replace(/[^0-9]/g, '');
  if (phone.startsWith('0')) phone = '62' + phone.slice(1);
  const text = encodeURIComponent(`Assalamu'alaikum Bapak/Ibu ${teacher.nama_guru}, mohon segera melengkapi Perangkat Pembelajaran (CP–TP) untuk mapel ${mapel.nama_mapel} (${props.academicYear} ${props.activeSemester}) di LMS. Terima kasih.`);
  return `https://wa.me/${phone}?text=${text}`;
};

const page = usePage();
const isSimpleMode = computed(() => (props.operationMode || page.props.app?.settings?.operation_mode) === 'SIMPLE');
const showInvalModal = ref(false);
const invalForm = useForm({
  id_class_subject: '',
  id_guru_pengganti: '',
  materi_log: '',
});

const submitInval = () => {
  invalForm.post('/admin/kbm/open-substitute', {
    preserveScroll: true,
    onSuccess: () => {
      showInvalModal.value = false;
      invalForm.reset();
    },
  });
};
const showCctvModal = ref(false);
const selectedClassDetail = ref(null);

// HLS Stream Video Player setup
const videoRefs = new Map();
const setVideoRef = (el, cls) => {
  if (el) {
    videoRefs.set(cls.id_kelas, { el, cls });
    initializeHlsPlayer(el, cls.cctv_url);
  } else {
    videoRefs.delete(cls.id_kelas);
  }
};

const initializeHlsPlayer = (videoEl, streamUrl) => {
  if (!videoEl || !streamUrl) return;
  
  // Clean up previous event listeners if any
  videoEl.onloadedmetadata = null;
  
  if (videoEl.canPlayType('application/vnd.apple.mpegurl')) {
    videoEl.src = streamUrl;
  } else {
    if (window.Hls) {
      setupHlsInstance(videoEl, streamUrl);
    } else {
      loadHlsScript(() => {
        setupHlsInstance(videoEl, streamUrl);
      });
    }
  }
};

const setupHlsInstance = (videoEl, streamUrl) => {
  if (!window.Hls) return;
  if (videoEl.hlsInstance) {
    videoEl.hlsInstance.destroy();
  }
  const hls = new window.Hls({
    maxMaxBufferLength: 10,
    liveSyncPosition: ~0,
  });
  hls.loadSource(streamUrl);
  hls.attachMedia(videoEl);
  videoEl.hlsInstance = hls;
};

const loadHlsScript = (callback) => {
  if (window.Hls) {
    callback();
    return;
  }
  const script = document.createElement('script');
  script.src = 'https://cdn.jsdelivr.net/npm/hls.js@1.4.12/dist/hls.min.js';
  script.onload = callback;
  document.head.appendChild(script);
};

const serverTime = ref(new Date());
let timer = null;

onMounted(() => {
  if (page.props.app?.current_time) {
    serverTime.value = new Date(page.props.app.current_time);
  }
  
  timer = setInterval(() => {
    serverTime.value = new Date(serverTime.value.getTime() + 1000);
  }, 1000);
});

onUnmounted(() => {
  if (timer) clearInterval(timer);
});

const currentClassesStatus = computed(() => {
  const schedules = page.props.app?.today_schedules || [];
  let classes = props.classes || [];
  
  const now = serverTime.value;
  const currentMinutes = now.getHours() * 60 + now.getMinutes();

  // 1. Tentukan shift mana yang sedang aktif saat ini
  const shiftBounds = {};
  schedules.forEach(s => {
    if (!s.waktu_mulai || !s.waktu_selesai) return;
    const [hStart, mStart] = s.waktu_mulai.split(':');
    const [hEnd, mEnd] = s.waktu_selesai.split(':');
    const startMins = parseInt(hStart) * 60 + parseInt(mStart);
    const endMins = parseInt(hEnd) * 60 + parseInt(mEnd);
    
    if (!shiftBounds[s.shift]) {
      shiftBounds[s.shift] = { min: startMins, max: endMins };
    } else {
      if (startMins < shiftBounds[s.shift].min) shiftBounds[s.shift].min = startMins;
      if (endMins > shiftBounds[s.shift].max) shiftBounds[s.shift].max = endMins;
    }
  });

  // Cari shift yang context-nya aktif (dengan buffer 60 menit sebelum dan sesudah)
  let activeContextShifts = Object.keys(shiftBounds).filter(shift => {
    const bounds = shiftBounds[shift];
    return currentMinutes >= (bounds.min - 60) && currentMinutes <= (bounds.max + 60);
  });

  // Jika tidak ada shift yang cocok (misal tengah malam), default ke shift pertama
  if (activeContextShifts.length === 0 && Object.keys(shiftBounds).length > 0) {
    activeContextShifts = [Object.keys(shiftBounds)[0]];
  }

  // Filter classes berdasarkan shift yang aktif
  if (activeContextShifts.length > 0) {
    classes = classes.filter(cls => activeContextShifts.includes(cls.shift_operasional));
  }

  return classes.map(cls => {
    // Cari jadwal aktif untuk shift kelas ini
    const activeSchedule = schedules.find(s => {
      if (s.shift !== cls.shift_operasional) return false;
      if (!s.waktu_mulai || !s.waktu_selesai) return false;
      const [hStart, mStart] = s.waktu_mulai.split(':');
      const [hEnd, mEnd] = s.waktu_selesai.split(':');
      const startMins = parseInt(hStart) * 60 + parseInt(mStart);
      const endMins = parseInt(hEnd) * 60 + parseInt(mEnd);
      return currentMinutes >= startMins && currentMinutes < endMins;
    });

    if (!activeSchedule) {
      return {
        ...cls,
        statusColor: 'bg-[#f1f5f9] border-slate-200',
        statusText: 'Di Luar Jam',
        icon: '⚪',
        details: null
      };
    }

    if (!activeSchedule.is_kbm) {
      return {
        ...cls,
        statusColor: 'bg-indigo-900/30 border-indigo-500/30 text-indigo-200',
        statusText: activeSchedule.keterangan,
        icon: '☕',
        details: null
      };
    }

    // Ada KBM, cari sesinya
    const session = props.live_kbm.find(s => Number(s.id_kelas) === Number(cls.id_kelas) && Number(s.jam_ke) === Number(activeSchedule.jam_ke));

    if (!session) {
      return {
        ...cls,
        statusColor: 'bg-red-900/40 border-red-500/50 text-red-200',
        statusText: 'Kelas Kosong (Tak Terjadwal)',
        icon: '❌',
        details: null
      };
    }

    let color, text, icon;
    if (session.status === 'HADIR') {
      color = 'bg-green-900/40 border-green-500/50 text-green-100';
      text = 'Guru Hadir';
      icon = '✅';
    } else if (session.status === 'TERLAMBAT') {
      color = 'bg-yellow-900/40 border-yellow-500/50 text-yellow-100';
      text = 'Guru Terlambat';
      icon = '⚠️';
    } else if (session.status === 'ALPA') {
      color = 'bg-red-900/60 border-red-500/80 text-red-100';
      text = 'Guru Alpa / Kosong';
      icon = '⛔';
    } else {
      color = 'bg-rose-900/40 border-rose-500/50 text-rose-200';
      text = 'Kosong / Belum Masuk';
      icon = '⏳';
    }

    return {
      ...cls,
      statusColor: color,
      statusText: text,
      icon: icon,
      details: {
        mapel: session.mapel,
        guru: session.guru,
        no_wa: session.no_wa,
        jam_ke: session.jam_ke,
        materi: session.materi_log,
        scan: session.scan_masuk,
        foto_selfie: session.foto_selfie,
        latitude: session.latitude,
        longitude: session.longitude,
      }
    };
  });
});

const getWaLinkForTeacher = (cls) => {
  if (!cls.details || !cls.details.no_wa) return '#';
  
  let cleanNumber = cls.details.no_wa.replace(/[^0-9]/g, '');
  if (cleanNumber.startsWith('0')) {
    cleanNumber = '62' + cleanNumber.slice(1);
  }
  
  const message = `Halo ${cls.details.guru}, jam pelajaran ${cls.details.mapel} di kelas ${cls.nama_kelas} belum masuk. Silakan masuk kelas.`;
  const encodedText = encodeURIComponent(message);
  
  return `https://wa.me/${cleanNumber}?text=${encodedText}`;
};

const navigation = [
  {
    label: 'Utama',
    items: [
      { href: '/admin/dashboard', icon: '📊', label: 'Dashboard' },
    ],
  },
  {
    label: 'Sekolah',
    items: [
      { href: '/admin/wali-kelas', icon: '👤', label: 'Wali Kelas' },
      { href: '/admin/siswa', icon: '👥', label: 'Data Siswa' },
      { href: '/admin/events', icon: '🗓️', label: 'Event & Libur' },
      { href: '/admin/kuesioner', icon: '⭐', label: 'Kuesioner Kinerja' },
    ],
  },
  {
    label: 'Konfigurasi',
    items: [
      { href: '/admin/piket', icon: '👮', label: 'Manajemen Piket' },
      { href: '/admin/jadwal-jp', icon: '⏰', label: 'Jadwal JP' },
      { href: '/admin/grade-config', icon: '⚖️', label: 'Bobot Nilai' },
      { href: '/admin/timeline', icon: '📅', label: 'Timeline' },
    ],
  },
  {
    label: 'Laporan',
    items: [
      { href: '/admin/monitoring-nilai', icon: '📈', label: 'Monitoring Nilai' },
      { href: '/admin/rapor', icon: '📋', label: 'Ekspor Rapor' },
      { href: '/admin/laporan-performa', icon: '🏆', label: 'Laporan Performa' },
      { href: '/admin/kehadiran-guru', icon: '📅', label: 'Kehadiran Guru' },
      { href: '/admin/jurnal', icon: '📓', label: 'Jurnal Tatap Muka' },
      { href: '/admin/laporan-kasus-siswa', icon: '⚡', label: 'Laporan Kasus' },
    ],
  },
];

const dashboardStats = computed(() => {
  if (isSimpleMode.value) {
    return [
      { label: 'Sesi Berjalan Hari Ini', value: props.stats?.total_sesi || 0, delta: 'Total Pertemuan', icon: '📚', color: '#3B82F6' },
      { label: 'Sedang Aktif', value: props.stats?.aktif_sekarang || 0, delta: 'Kelas Dibuka', icon: '🟢', color: '#22C55E' },
      { label: 'Selesai Hari Ini', value: props.stats?.selesai_hari_ini || 0, delta: 'Ditutup Guru', icon: '☑️', color: '#6366F1' },
      { label: 'Total JP Hari Ini', value: props.stats?.total_jp_hari_ini || 0, delta: 'JP Terealisasi', icon: '⚡', color: '#10B981' },
    ];
  }
  return [
    { label: 'Sesi KBM Hari Ini', value: props.stats?.total_sesi || 0, delta: 'Total Sesi', icon: '📚', color: '#3B82F6' },
    { label: 'Sesi Hadir', value: props.stats?.hadir || 0, delta: 'Guru Mengajar', icon: '🟢', color: '#22C55E' },
    { label: 'Terlambat', value: props.stats?.terlambat || 0, delta: 'Perlu Perhatian', icon: '🟡', color: '#F59E0B' },
    { label: 'Alpa / Kosong', value: props.stats?.alpa || 0, delta: 'Tindakan Segera', icon: '🔴', color: '#EF4444' },
  ];
});

const statusBadge = (s) => {
  return {
    'HADIR': 'bg-green-500/10 text-green-400 border border-green-500/20 px-2 py-0.5 rounded text-xs font-bold',
    'AKTIF': 'bg-blue-500/10 text-blue-400 border border-blue-500/20 px-2 py-0.5 rounded text-xs font-bold',
    'TERLAMBAT': 'bg-yellow-500/10 text-yellow-400 border border-yellow-500/20 px-2 py-0.5 rounded text-xs font-bold',
    'PENDING': 'bg-slate-500/10 text-slate-600 border border-slate-500/20 px-2 py-0.5 rounded text-xs font-bold',
    'ALPA': 'bg-red-500/10 text-red-400 border border-red-500/20 px-2 py-0.5 rounded text-xs font-bold',
  }[s] || 'bg-slate-500/10 text-slate-600 border border-slate-500/20 px-2 py-0.5 rounded text-xs font-bold';
};
</script>
