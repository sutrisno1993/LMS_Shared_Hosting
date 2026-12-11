<template>
  <Head :title="`Pantau Kelas ${kelas?.nama_kelas} — ${tanggal}`" />

  <div class="min-h-screen bg-[#f8fafc] text-slate-100 pb-16">
    <!-- TOP HEADER -->
    <header class="sticky top-0 z-30 bg-[#ffffff]/90 backdrop-blur-md border-b border-slate-200">
      <div class="max-w-4xl mx-auto px-4 py-3.5 flex items-center justify-between gap-3">
        <div class="flex items-center gap-3 min-w-0">
          <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-indigo-500 to-violet-600 flex items-center justify-center text-lg shadow-lg flex-shrink-0">
            🎓
          </div>
          <div class="min-w-0">
            <div class="flex items-center gap-2 flex-wrap">
              <h1 class="font-black text-sm sm:text-base text-slate-900 truncate">Kelas {{ kelas?.nama_kelas }}</h1>
              <span class="px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 text-[10px] font-black">
                🔒 Wali Murid (Read-Only)
              </span>
            </div>
            <p class="text-[11px] text-slate-600 truncate">
              {{ schoolName }} • Wali Kelas: {{ kelas?.wali_kelas }}
            </p>
          </div>
        </div>

        <button
          type="button"
          @click="refreshData"
          :disabled="isRefreshing"
          class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 border border-slate-200 text-xs font-bold text-slate-900 flex items-center gap-1.5 flex-shrink-0"
        >
          <span :class="{ 'animate-spin': isRefreshing }">🔄</span>
          <span class="hidden sm:inline">Perbarui</span>
        </button>
      </div>
    </header>

    <main class="max-w-4xl mx-auto px-4 pt-5 space-y-5">
      <!-- INFO TANGGAL & PEMILIH CEPAT DETAIL 1 ANAK -->
      <div class="rounded-2xl border border-indigo-500/30 bg-gradient-to-br from-indigo-950/60 via-[#f8fafc] to-[#ffffff] p-4 sm:p-5 space-y-4 shadow-xl">
        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
          <span class="font-bold text-indigo-300">📅 Laporan Hari: {{ formattedTanggal }}</span>
          <span class="text-[11px] text-slate-600 font-mono">Update: {{ lastUpdated }} • T.A {{ academicYear }} ({{ semester }})</span>
        </div>

        <div class="space-y-1.5">
          <label class="block text-[11px] font-black uppercase tracking-wider text-emerald-300">
            🎯 Pilih Nama Anak untuk Melihat Rapor Berjalan, Peringkat &amp; Kehadiran Lengkap:
          </label>
          <div class="flex flex-col sm:flex-row gap-2">
            <select
              v-model="pickedStudentId"
              @change="openPickedStudent"
              class="flex-1 bg-[#f8fafc] border border-slate-200 rounded-xl px-4 py-3 text-sm font-bold text-slate-900 outline-none focus:border-indigo-400"
            >
              <option :value="null">-- Pilih Nama Siswa ({{ (studentProfiles || []).length }} Siswa) --</option>
              <option v-for="sp in studentProfiles" :key="sp.id_siswa" :value="sp.id_siswa">
                {{ sp.nama_siswa }} ({{ sp.nis }}){{ sp.peringkat ? ` — Peringkat #${sp.peringkat}` : '' }}
              </option>
            </select>
            <button
              v-if="pickedStudentId"
              type="button"
              @click="openPickedStudent"
              class="px-5 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-black whitespace-nowrap shadow-lg"
            >
              📄 Lihat Detail Anak
            </button>
          </div>
        </div>
      </div>

      <!-- TAB NAVIGATION -->
      <div class="grid grid-cols-2 bg-[#f8fafc] border border-slate-200 rounded-2xl p-1 gap-1">
        <button
          type="button"
          @click="activeTab = 'TODAY'"
          class="py-2.5 px-3 rounded-xl text-xs font-black transition-all flex items-center justify-center gap-1.5"
          :class="activeTab === 'TODAY' ? 'bg-indigo-600 text-white shadow-lg' : 'text-slate-600 hover:text-slate-900'"
        >
          <span>🏫</span> Kegiatan &amp; Absen Hari Ini
        </button>
        <button
          type="button"
          @click="activeTab = 'GRADES'"
          class="py-2.5 px-3 rounded-xl text-xs font-black transition-all flex items-center justify-center gap-1.5"
          :class="activeTab === 'GRADES' ? 'bg-indigo-600 text-white shadow-lg' : 'text-slate-600 hover:text-slate-900'"
        >
          <span>🏆</span> Nilai &amp; Peringkat Berjalan
        </button>
      </div>

      <!-- =================================================================== -->
      <!-- TAB 1: KEGIATAN PAGI, KEHADIRAN & TIMELINE KBM GURU HARI INI        -->
      <!-- =================================================================== -->
      <div v-if="activeTab === 'TODAY'" class="space-y-5">
        <!-- A. FOTO KEGIATAN SISWA DI KELAS PAGI INI -->
        <section class="rounded-2xl border border-slate-200 bg-[#f8fafc] p-4 sm:p-5 space-y-3">
          <div class="flex items-center justify-between gap-2">
            <h2 class="font-black text-sm text-slate-900 flex items-center gap-2">
              <span>📸</span> Suasana &amp; Kegiatan Kelas Pagi Ini
            </h2>
            <span class="text-[11px] text-slate-600">{{ (morningActivity?.photos || []).length }} Foto</span>
          </div>

          <p v-if="morningActivity?.caption" class="text-xs text-indigo-200 bg-indigo-500/10 border border-indigo-500/20 px-3.5 py-2.5 rounded-xl">
            "{{ morningActivity.caption }}"
          </p>

          <div v-if="morningActivity?.photos && morningActivity.photos.length > 0" class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div
              v-for="(photo, i) in morningActivity.photos"
              :key="i"
              @click="zoomPhoto = photo"
              class="rounded-xl overflow-hidden border border-slate-200 aspect-[4/3] bg-black/40 cursor-pointer hover:border-indigo-400 transition-all"
            >
              <img :src="photo" alt="Kegiatan Kelas" class="w-full h-full object-cover" />
            </div>
          </div>
          <div v-else class="text-xs text-slate-500 italic py-2">
            Belum ada foto kegiatan pagi yang diunggah perwakilan kelas hari ini.
          </div>
        </section>

        <!-- B. RINGKASAN KEHADIRAN & KETERLAMBATAN HARI INI -->
        <section class="rounded-2xl border border-slate-200 bg-[#f8fafc] p-4 sm:p-5 space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-black text-sm text-slate-900 flex items-center gap-2">
              <span>📋</span> Laporan Kehadiran Siswa Hari Ini
            </h2>
            <span
              class="text-[10px] font-bold px-2.5 py-0.5 rounded-full"
              :class="attendanceSummary?.sudah_diinput ? 'bg-emerald-500/15 text-emerald-300' : 'bg-amber-500/15 text-amber-300'"
            >
              {{ attendanceSummary?.sudah_diinput ? '✓ Sudah Direkap' : '⏳ Menunggu Rekap Pagi' }}
            </span>
          </div>

          <div class="grid grid-cols-5 gap-2 text-center">
            <div class="p-2.5 rounded-xl bg-emerald-500/10 border border-emerald-500/20">
              <div class="text-lg sm:text-xl font-black text-emerald-400">{{ attendanceSummary?.hadir || 0 }}</div>
              <div class="text-[10px] text-slate-700 font-bold">Hadir</div>
            </div>
            <div class="p-2.5 rounded-xl bg-amber-500/10 border border-amber-500/20">
              <div class="text-lg sm:text-xl font-black text-amber-300">{{ attendanceSummary?.terlambat || 0 }}</div>
              <div class="text-[10px] text-slate-700 font-bold">Telat</div>
            </div>
            <div class="p-2.5 rounded-xl bg-sky-500/10 border border-sky-500/20">
              <div class="text-lg sm:text-xl font-black text-sky-300">{{ attendanceSummary?.sakit || 0 }}</div>
              <div class="text-[10px] text-slate-700 font-bold">Sakit</div>
            </div>
            <div class="p-2.5 rounded-xl bg-indigo-500/10 border border-indigo-500/20">
              <div class="text-lg sm:text-xl font-black text-indigo-300">{{ attendanceSummary?.izin || 0 }}</div>
              <div class="text-[10px] text-slate-700 font-bold">Izin</div>
            </div>
            <div class="p-2.5 rounded-xl bg-rose-500/10 border border-rose-500/20">
              <div class="text-lg sm:text-xl font-black text-rose-400">{{ attendanceSummary?.alpa || 0 }}</div>
              <div class="text-[10px] text-slate-700 font-bold">Alfa</div>
            </div>
          </div>

          <!-- Sorotan Siswa Terlambat & Tidak Hadir Hari Ini -->
          <div v-if="notableAttendanceToday.length > 0" class="space-y-2 pt-1">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-600">
              Catatan Keterlambatan &amp; Ketidakhadiran Hari Ini:
            </div>
            <div
              v-for="st in notableAttendanceToday"
              :key="'not-'+st.id_siswa"
              @click="openStudentModalById(st.id_siswa)"
              class="p-3 rounded-xl bg-black/30 border border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2 cursor-pointer hover:border-indigo-500/40"
            >
              <div>
                <div class="text-xs font-bold text-slate-900">{{ st.nama_siswa }}</div>
                <div v-if="st.is_terlambat && st.status === 'HADIR'" class="text-[11px] text-amber-300 mt-0.5">
                  ⏰ Tiba pukul {{ st.waktu_datang || '-' }} • Keterangan: {{ st.alasan_terlambat }}
                </div>
                <div v-else-if="st.keterangan" class="text-[11px] text-slate-600 mt-0.5">
                  Keterangan: {{ st.keterangan }}
                </div>
              </div>
              <span class="self-start sm:self-center px-2.5 py-1 rounded-lg text-[10px] font-black" :class="statusPillClass(st)">
                {{ st.is_terlambat && st.status === 'HADIR' ? 'HADIR (TERLAMBAT)' : (st.status === 'ALPA' ? 'ALFA' : st.status) }}
              </span>
            </div>
          </div>

          <div class="pt-1">
            <button
              type="button"
              @click="showFullAttendance = !showFullAttendance"
              class="text-xs font-bold text-indigo-300 hover:text-indigo-200"
            >
              {{ showFullAttendance ? '▴ Sembunyikan daftar seluruh siswa' : `▾ Lihat daftar kehadiran seluruh siswa (${(dailyList || []).length} siswa)` }}
            </button>
          </div>

          <div v-if="showFullAttendance" class="divide-y divide-slate-200 border-t border-slate-200 pt-2">
            <div
              v-for="(st, idx) in dailyList"
              :key="st.id_siswa"
              @click="openStudentModalById(st.id_siswa)"
              class="py-2.5 px-2 flex items-center justify-between gap-2 text-xs hover:bg-white/[0.03] rounded-lg cursor-pointer"
            >
              <div class="min-w-0">
                <span class="text-slate-500 font-mono mr-2">{{ idx + 1 }}.</span>
                <span class="font-semibold text-slate-900">{{ st.nama_siswa }}</span>
                <div v-if="st.is_terlambat && st.status === 'HADIR'" class="text-[11px] text-amber-300 ml-5">
                  ⏰ Telat ({{ st.waktu_datang || '-' }}) — {{ st.alasan_terlambat }}
                </div>
              </div>
              <span class="px-2.5 py-0.5 rounded-md text-[10px] font-black whitespace-nowrap" :class="statusPillClass(st)">
                {{ st.is_terlambat && st.status === 'HADIR' ? 'TERLAMBAT' : (st.status === 'ALPA' ? 'ALFA' : st.status) }}
              </span>
            </div>
          </div>
        </section>

        <!-- C. TIMELINE KEGIATAN BELAJAR MENGAJAR (KBM) GURU HARI INI -->
        <section class="rounded-2xl border border-slate-200 bg-[#f8fafc] p-4 sm:p-5 space-y-4">
          <div class="flex items-center justify-between gap-2">
            <div>
              <h2 class="font-black text-sm text-slate-900 flex items-center gap-2">
                <span>👨‍🏫</span> Kegiatan Belajar Mengajar (KBM) di Kelas Hari Ini
              </h2>
              <p class="text-[11px] text-slate-600 mt-0.5">Otomatis bertambah setiap guru masuk kelas, mengisi materi &amp; mengunggah dokumentasi KBM.</p>
            </div>
            <span class="px-2.5 py-1 rounded-full bg-indigo-500/15 text-indigo-300 text-[11px] font-bold">
              {{ (kbmTimeline || []).length }} Sesi
            </span>
          </div>

          <div v-if="!kbmTimeline || kbmTimeline.length === 0" class="p-8 text-center text-xs text-slate-500 border border-dashed border-slate-200 rounded-xl">
            Belum ada sesi guru yang dimulai di kelas pada tanggal ini.
          </div>

          <div v-else class="space-y-3.5">
            <div
              v-for="(ses, idx) in kbmTimeline"
              :key="ses.id"
              class="rounded-2xl border p-4 space-y-3"
              :class="ses.status_sesi === 'AKTIF' ? 'border-emerald-500/40 bg-emerald-500/[0.06]' : 'border-slate-200 bg-black/25'"
            >
              <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                  <div class="flex flex-wrap items-center gap-2">
                    <span class="px-2 py-0.5 rounded bg-indigo-500/20 text-indigo-300 font-mono text-[10px] font-black">
                      Sesi {{ idx + 1 }} • {{ ses.jumlah_jp }} JP
                    </span>
                    <span
                      class="px-2 py-0.5 rounded-full text-[10px] font-black"
                      :class="ses.status_sesi === 'AKTIF' ? 'bg-emerald-500/20 text-emerald-300 animate-pulse' : 'bg-sky-500/15 text-sky-300'"
                    >
                      {{ ses.status_sesi === 'AKTIF' ? '🟢 Sedang Berlangsung' : '✓ Selesai' }}
                    </span>
                  </div>
                  <h3 class="font-black text-base text-slate-900 mt-1.5">{{ ses.mapel }}</h3>
                  <div class="text-xs text-slate-700">👨‍🏫 Guru: <strong class="text-slate-900">{{ ses.guru }}</strong></div>
                </div>
                <div v-if="ses.waktu_mulai" class="text-[11px] font-mono text-slate-600">
                  🕐 {{ ses.waktu_mulai }}{{ ses.waktu_selesai ? ` - ${ses.waktu_selesai}` : '' }}
                </div>
              </div>

              <!-- Sedang Belajar Apa -->
              <div class="p-3 rounded-xl bg-black/30 border border-slate-200 text-xs">
                <div class="text-[10px] uppercase font-bold text-indigo-300 mb-0.5">📖 Materi / Kegiatan Pembelajaran:</div>
                <div class="text-slate-800 leading-relaxed">{{ ses.materi_log }}</div>
              </div>

              <!-- Foto Kegiatan KBM Guru bersama Siswa -->
              <div v-if="ses.foto_kbm" class="space-y-1">
                <div class="text-[10px] uppercase font-bold text-slate-600">📸 Foto Kegiatan KBM di Kelas:</div>
                <div
                  @click="zoomPhoto = ses.foto_kbm"
                  class="rounded-xl overflow-hidden border border-slate-200 max-w-sm aspect-[4/3] bg-black/40 cursor-pointer hover:border-indigo-400"
                >
                  <img :src="ses.foto_kbm" alt="Foto KBM" class="w-full h-full object-cover" />
                </div>
              </div>

              <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-600 pt-1 border-t border-slate-200">
                <span>Hadir di sesi ini: <strong class="text-emerald-400">{{ ses.hadir_count }} siswa</strong></span>
                <span v-if="ses.tidak_hadir_count > 0" class="text-amber-300">
                  Tidak hadir: {{ ses.tidak_hadir_list.map(a => `${a.nama_siswa} (${a.status})`).join(', ') }}
                </span>
              </div>
            </div>
          </div>
        </section>
      </div>

      <!-- =================================================================== -->
      <!-- TAB 2: PERINGKAT BERJALAN & MONITORING NILAI                        -->
      <!-- =================================================================== -->
      <div v-else class="space-y-5">
        <div class="rounded-2xl border border-indigo-500/25 bg-indigo-500/10 p-4 text-xs text-indigo-100 leading-relaxed">
          📊 <strong>Monitoring Nilai &amp; Peringkat Berjalan (Read-Only)</strong> dihitung secara otomatis berdasarkan nilai tugas/formatif, ulangan, STS, SAS, dan kehadiran yang sudah diinput oleh bapak/ibu guru mata pelajaran hingga saat ini. Ketuk nama siswa untuk melihat rincian nilai per mata pelajaran.
        </div>

        <template v-if="showRanking && leaderboard && leaderboard.length > 0">
          <!-- PODIUM 3 BESAR -->
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div
              v-for="top in leaderboard.slice(0, 3)"
              :key="'top-'+top.id_siswa"
              @click="openStudentModalById(top.id_siswa)"
              class="rounded-2xl border p-4 cursor-pointer transition-all hover:-translate-y-0.5"
              :class="top.peringkat === 1
                ? 'border-amber-400/50 bg-gradient-to-br from-amber-500/15 to-[#f8fafc]'
                : top.peringkat === 2
                  ? 'border-slate-300/40 bg-gradient-to-br from-slate-400/10 to-[#f8fafc]'
                  : 'border-orange-500/40 bg-gradient-to-br from-orange-500/10 to-[#f8fafc]'"
            >
              <div class="flex items-center justify-between">
                <span class="text-2xl">{{ top.peringkat === 1 ? '🥇' : top.peringkat === 2 ? '🥈' : '🥉' }}</span>
                <span class="text-xs font-black px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-900">
                  Peringkat #{{ top.peringkat }}
                </span>
              </div>
              <div class="font-black text-sm text-slate-900 mt-2 truncate">{{ top.nama_siswa }}</div>
              <div class="flex items-end justify-between mt-2">
                <div class="text-[11px] text-slate-600">{{ top.mapel_dinilai }}/{{ top.total_mapel }} Mapel • {{ top.kehadiran_pct }}% Hadir</div>
                <div class="text-xl font-black text-emerald-400 font-mono">{{ top.rata_rata_nilai ?? '-' }}</div>
              </div>
            </div>
          </div>

          <!-- TABEL PERINGKAT BERJALAN LENGKAP -->
          <div class="rounded-2xl border border-slate-200 bg-[#f8fafc] overflow-hidden">
            <div class="p-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
              <h3 class="font-black text-sm text-slate-900">Daftar Peringkat Berjalan Kelas</h3>
              <input
                v-model="rankSearch"
                type="text"
                placeholder="🔍 Cari nama anak..."
                class="bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2 text-xs text-slate-900 placeholder-slate-500 outline-none focus:border-indigo-500 w-56"
              />
            </div>

            <div class="overflow-x-auto">
              <table class="w-full text-left">
                <thead>
                  <tr class="border-b border-slate-200 bg-black/30 text-[10px] font-bold uppercase text-slate-600">
                    <th class="px-4 py-3 w-16 text-center">Rank</th>
                    <th class="px-4 py-3">Nama Siswa</th>
                    <th class="px-4 py-3 text-center">Mapel Dinilai</th>
                    <th class="px-4 py-3 text-center">Kehadiran</th>
                    <th class="px-4 py-3 text-center">Rata-Rata</th>
                    <th class="px-4 py-3 text-right">Rincian</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 text-xs">
                  <tr
                    v-for="row in filteredLeaderboard"
                    :key="row.id_siswa"
                    @click="openStudentModalById(row.id_siswa)"
                    class="hover:bg-white/[0.04] cursor-pointer transition-colors"
                  >
                    <td class="px-4 py-3 text-center font-black font-mono text-sm">
                      <span v-if="row.peringkat === 1" class="text-amber-300">#1 🥇</span>
                      <span v-else-if="row.peringkat === 2" class="text-slate-800">#2 🥈</span>
                      <span v-else-if="row.peringkat === 3" class="text-orange-300">#3 🥉</span>
                      <span v-else class="text-slate-600">#{{ row.peringkat }}</span>
                    </td>
                    <td class="px-4 py-3">
                      <div class="font-bold text-slate-900">{{ row.nama_siswa }}</div>
                      <div class="text-[10px] text-slate-500 font-mono">NIS: {{ row.nis }}</div>
                    </td>
                    <td class="px-4 py-3 text-center font-mono text-slate-700">{{ row.mapel_dinilai }} / {{ row.total_mapel }}</td>
                    <td class="px-4 py-3 text-center font-mono font-bold" :class="row.kehadiran_pct < 85 ? 'text-rose-400' : 'text-emerald-400'">
                      {{ row.kehadiran_pct }}%
                    </td>
                    <td class="px-4 py-3 text-center font-mono font-black text-sm text-indigo-300">
                      {{ row.rata_rata_nilai ?? 'Belum ada' }}
                    </td>
                    <td class="px-4 py-3 text-right">
                      <span class="px-2.5 py-1 rounded-lg bg-indigo-500/15 text-indigo-300 font-bold text-[11px]">
                        Detail →
                      </span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </template>

        <div v-else class="rounded-2xl border border-slate-200 bg-[#f8fafc] p-8 text-center text-xs text-slate-600">
          Daftar peringkat kelas disembunyikan oleh Wali Kelas. Silakan pilih nama anak Anda pada kotak pilihan di bagian atas halaman untuk melihat rincian nilai mata pelajarannya.
        </div>
      </div>
    </main>

    <!-- ===================================================================== -->
    <!-- MODAL DETAIL LENGKAP 1 ANAK (PICK DETAIL SATU ANAK - READ ONLY)       -->
    <!-- ===================================================================== -->
    <div
      v-if="selectedProfile"
      class="fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-end sm:items-center justify-center p-0 sm:p-4"
      @click.self="selectedProfile = null"
    >
      <div class="bg-[#ffffff] border border-slate-200 rounded-t-3xl sm:rounded-2xl w-full max-w-3xl max-h-[92vh] flex flex-col overflow-hidden shadow-2xl">
        <!-- Modal Header -->
        <div class="px-5 py-4 border-b border-slate-200 bg-gradient-to-r from-indigo-900/50 to-[#f8fafc] flex items-start justify-between gap-3">
          <div>
            <div class="flex flex-wrap items-center gap-2">
              <h3 class="font-black text-base sm:text-lg text-slate-900">{{ selectedProfile.nama_siswa }}</h3>
              <span v-if="selectedProfile.peringkat" class="px-2.5 py-0.5 rounded-full bg-amber-500/20 text-amber-300 border border-amber-500/30 text-xs font-black">
                🏆 Peringkat Berjalan #{{ selectedProfile.peringkat }} dari {{ (studentProfiles || []).length }}
              </span>
            </div>
            <p class="text-xs text-slate-600 font-mono mt-0.5">
              NIS: {{ selectedProfile.nis }} • Kelas {{ kelas?.nama_kelas }}
            </p>
          </div>
          <button
            type="button"
            @click="selectedProfile = null"
            class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-900 font-bold flex items-center justify-center"
          >
            ✕
          </button>
        </div>

        <!-- Modal Body -->
        <div class="p-5 overflow-y-auto space-y-5">
          <!-- Ringkasan Statistik Anak -->
          <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div class="p-3.5 rounded-xl bg-indigo-500/10 border border-indigo-500/25">
              <div class="text-[10px] font-bold uppercase text-indigo-300">Rata-Rata Berjalan</div>
              <div class="text-2xl font-black text-slate-900 font-mono mt-0.5">{{ selectedProfile.rata_rata_nilai ?? '-' }}</div>
              <div class="text-[10px] text-slate-600">{{ selectedProfile.mapel_dinilai }}/{{ selectedProfile.total_mapel }} mapel dinilai</div>
            </div>
            <div class="p-3.5 rounded-xl bg-emerald-500/10 border border-emerald-500/25">
              <div class="text-[10px] font-bold uppercase text-emerald-300">Kehadiran Semester</div>
              <div class="text-2xl font-black text-emerald-400 font-mono mt-0.5">{{ selectedProfile.kehadiran_pct }}%</div>
              <div class="text-[10px] text-slate-600">{{ selectedProfile.rekap_semester?.hadir || 0 }} hari hadir</div>
            </div>
            <div class="p-3.5 rounded-xl bg-amber-500/10 border border-amber-500/25">
              <div class="text-[10px] font-bold uppercase text-amber-300">Keterlambatan</div>
              <div class="text-2xl font-black text-amber-300 font-mono mt-0.5">{{ selectedProfile.rekap_semester?.terlambat || 0 }}x</div>
              <div class="text-[10px] text-slate-600">Catatan piket semester</div>
            </div>
            <div class="p-3.5 rounded-xl bg-slate-100 border border-slate-200">
              <div class="text-[10px] font-bold uppercase text-slate-600">Sakit / Izin / Alfa</div>
              <div class="text-base font-black text-slate-900 font-mono mt-1.5">
                <span class="text-sky-300">{{ selectedProfile.rekap_semester?.sakit || 0 }}S</span> •
                <span class="text-indigo-300">{{ selectedProfile.rekap_semester?.izin || 0 }}I</span> •
                <span class="text-rose-400">{{ selectedProfile.rekap_semester?.alpa || 0 }}A</span>
              </div>
              <div class="text-[10px] text-slate-500">Akumulasi hari</div>
            </div>
          </div>

          <!-- Riwayat Keterlambatan Anak (Jika Ada) -->
          <div v-if="selectedProfile.riwayat_terlambat && selectedProfile.riwayat_terlambat.length > 0" class="rounded-xl border border-amber-500/25 bg-amber-500/[0.06] p-3.5 space-y-2">
            <div class="text-xs font-black text-amber-300">⏰ Riwayat Keterlambatan Siswa:</div>
            <div
              v-for="(lt, i) in selectedProfile.riwayat_terlambat"
              :key="i"
              class="text-xs text-slate-800 flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-1.5 last:border-0 last:pb-0"
            >
              <span><strong class="font-mono text-amber-200">{{ lt.tanggal }}</strong> {{ lt.waktu ? `(${lt.waktu})` : '' }} — {{ lt.alasan }}</span>
              <span v-if="lt.tindakan" class="text-[10px] text-slate-600">Pembinaan: {{ lt.tindakan }}</span>
            </div>
          </div>

          <!-- Tabel Rincian Nilai Semua Mata Pelajaran -->
          <div class="space-y-2.5">
            <h4 class="font-black text-xs uppercase tracking-wider text-slate-700">
              📚 Rincian Monitoring Nilai per Mata Pelajaran ({{ selectedProfile.subjects?.length || 0 }} Mapel)
            </h4>

            <div class="space-y-2.5">
              <div
                v-for="sub in selectedProfile.subjects"
                :key="sub.id_mapel"
                class="rounded-xl border border-slate-200 bg-[#f8fafc] p-3.5 space-y-2"
              >
                <div class="flex flex-wrap items-start justify-between gap-2">
                  <div>
                    <div class="font-bold text-xs sm:text-sm text-slate-900">{{ sub.nama_mapel }}</div>
                    <div class="text-[11px] text-slate-600">Guru: {{ sub.guru }} • KKM: {{ sub.kkm }}</div>
                  </div>
                  <div class="text-right">
                    <div v-if="sub.nilai_berjalan !== null" class="flex items-center gap-2">
                      <span
                        class="px-2 py-0.5 rounded text-[10px] font-black"
                        :class="sub.tuntas ? 'bg-emerald-500/20 text-emerald-300' : 'bg-rose-500/20 text-rose-300'"
                      >
                        {{ sub.tuntas ? 'Tuntas' : 'Di Bawah KKM' }}
                      </span>
                      <span class="text-lg font-black font-mono text-slate-900">{{ sub.nilai_berjalan }}</span>
                    </div>
                    <span v-else class="text-[11px] text-slate-500 italic">Belum ada nilai</span>
                  </div>
                </div>

                <div class="grid grid-cols-4 gap-2 pt-1 text-center text-[11px]">
                  <div class="p-1.5 rounded-lg bg-black/30">
                    <div class="text-[9px] text-slate-500 uppercase">Tugas/UH</div>
                    <div class="font-bold font-mono text-slate-800">{{ sub.rata_tugas ?? '-' }}</div>
                  </div>
                  <div class="p-1.5 rounded-lg bg-black/30">
                    <div class="text-[9px] text-slate-500 uppercase">STS</div>
                    <div class="font-bold font-mono text-slate-800">{{ sub.sts ?? '-' }}</div>
                  </div>
                  <div class="p-1.5 rounded-lg bg-black/30">
                    <div class="text-[9px] text-slate-500 uppercase">SAS</div>
                    <div class="font-bold font-mono text-slate-800">{{ sub.sas ?? '-' }}</div>
                  </div>
                  <div class="p-1.5 rounded-lg bg-black/30">
                    <div class="text-[9px] text-slate-500 uppercase">Hadir Sesi</div>
                    <div class="font-bold font-mono text-emerald-400">{{ sub.kehadiran_pct }}%</div>
                  </div>
                </div>

                <!-- Skor Asesmen Individual bila ada -->
                <div v-if="sub.asesmen_items && sub.asesmen_items.length > 0" class="flex flex-wrap gap-1.5 pt-1">
                  <span
                    v-for="(ai, idx) in sub.asesmen_items"
                    :key="idx"
                    class="px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 text-[10px] text-slate-700"
                  >
                    {{ ai.nama }}: <strong class="text-indigo-300 font-mono">{{ ai.nilai }}</strong>
                  </span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- LIGHTBOX ZOOM FOTO -->
    <div
      v-if="zoomPhoto"
      @click="zoomPhoto = null"
      class="fixed inset-0 z-50 bg-black/90 flex items-center justify-center p-4 cursor-zoom-out"
    >
      <img :src="zoomPhoto" alt="Zoom Foto" class="max-w-full max-h-[90vh] rounded-2xl shadow-2xl object-contain" />
    </div>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';

const props = defineProps({
  schoolName: String,
  academicYear: String,
  semester: String,
  tanggal: String,
  kelas: Object,
  morningActivity: Object,
  attendanceSummary: Object,
  dailyList: Array,
  kbmTimeline: Array,
  showRanking: Boolean,
  leaderboard: Array,
  studentProfiles: Array,
  lastUpdated: String,
});

const activeTab = ref('TODAY');
const isRefreshing = ref(false);
const showFullAttendance = ref(false);
const rankSearch = ref('');
const pickedStudentId = ref(null);
const selectedProfile = ref(null);
const zoomPhoto = ref(null);

const formattedTanggal = computed(() => {
  if (!props.tanggal) return '-';
  try {
    return new Date(`${props.tanggal}T00:00:00`).toLocaleDateString('id-ID', {
      weekday: 'long',
      day: 'numeric',
      month: 'long',
      year: 'numeric',
    });
  } catch {
    return props.tanggal;
  }
});

const notableAttendanceToday = computed(() => {
  return (props.dailyList || []).filter((s) => s.status !== 'HADIR' || s.is_terlambat);
});

const filteredLeaderboard = computed(() => {
  if (!rankSearch.value) return props.leaderboard || [];
  const q = rankSearch.value.toLowerCase();
  return (props.leaderboard || []).filter(
    (r) => r.nama_siswa?.toLowerCase().includes(q) || String(r.nis || '').includes(q)
  );
});

const statusPillClass = (st) => {
  if (st.is_terlambat && st.status === 'HADIR') return 'bg-amber-500/20 text-amber-300 border border-amber-500/30';
  if (st.status === 'HADIR') return 'bg-emerald-500/15 text-emerald-300';
  if (st.status === 'SAKIT') return 'bg-sky-500/20 text-sky-300';
  if (st.status === 'IZIN') return 'bg-indigo-500/20 text-indigo-300';
  return 'bg-rose-500/20 text-rose-300';
};

const openStudentModalById = (idSiswa) => {
  const found = (props.studentProfiles || []).find((p) => p.id_siswa === idSiswa);
  if (found) {
    pickedStudentId.value = idSiswa;
    selectedProfile.value = found;
  }
};

const openPickedStudent = () => {
  if (!pickedStudentId.value) return;
  openStudentModalById(pickedStudentId.value);
};

const refreshData = () => {
  isRefreshing.value = true;
  router.reload({
    onFinish: () => { isRefreshing.value = false; },
  });
};
</script>
