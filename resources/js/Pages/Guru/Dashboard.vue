<template>
  <Head title="Dashboard Guru" />

  <AppLayout
    title="Dashboard"
    :subtitle="`Selamat ${greeting}, ${$page.props.auth?.user?.name}`"
    :navigation="navigation"
  >
    <template #topbar-actions>
      <span class="text-xs text-slate-500 font-mono">
        🕐 {{ currentTime }}
      </span>
    </template>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

      <!-- LEFT: Mode Sederhana (On-Demand) ATAU Mode Pro (Jadwal Hari Ini) (2/3) -->
      <div v-if="isSimpleMode" class="col-span-1 lg:col-span-2 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h2 class="text-base font-bold text-slate-900">Kelas &amp; Mata Pelajaran Saya</h2>
            <p class="text-xs text-slate-500">{{ todayLabel }} • Bebas waktu (maks. 1 sesi per kelas &amp; mapel per hari)</p>
          </div>
          <div class="flex items-center gap-2.5">
            <a v-if="isPiketToday" href="/guru/tugas-piket" class="flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl text-xs font-bold text-white bg-gradient-to-r from-red-600 to-red-500 hover:from-red-500 hover:to-red-400 transition-all shadow-md">
              👮 Tugas Piket Hari Ini
            </a>
            <span class="px-3 py-1.5 rounded-full text-xs font-bold bg-emerald-500/10 border border-emerald-500/20 text-emerald-400">
              ⚡ {{ (simpleAllocations || []).length }} Kelas Diampu
            </span>
          </div>
        </div>

        <!-- Sesi Aktif Hari Ini (1 Klik Lanjutkan Mengajar) -->
        <div v-if="activeSessionsToday && activeSessionsToday.length > 0" class="rounded-2xl border border-emerald-500/40 bg-emerald-500/10 p-4 space-y-2.5">
          <div class="text-xs font-black uppercase tracking-wider text-emerald-500 flex items-center gap-2">
            <span>🟢</span> Sesi Mengajar Sedang Berjalan Hari Ini
          </div>
          <div
            v-for="act in activeSessionsToday"
            :key="'act-'+act.id"
            class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3 rounded-xl bg-[#ffffff] border border-emerald-500/25"
          >
            <div>
              <div class="font-bold text-sm text-slate-900">{{ act.nama_mapel }} — {{ act.nama_kelas }}</div>
              <div class="text-xs text-slate-500 mt-0.5">Dimulai pukul {{ act.waktu_mulai }}</div>
            </div>
            <a
              :href="`/guru/sesi-kbm/${act.id}`"
              class="px-4 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white text-center transition-all"
            >
              🟢 Lanjutkan Mengajar →
            </a>
          </div>
        </div>

        <!-- Pengingat Kiriman Tugas Belum Dinilai -->
        <div v-if="ungradedTasks && ungradedTasks.length > 0" class="rounded-2xl border border-indigo-500/30 bg-indigo-500/5 p-4 space-y-2.5">
          <div class="text-xs font-black uppercase tracking-wider text-indigo-500 flex items-center gap-2">
            <span>📝</span> Kiriman Tugas Belum Dinilai
          </div>
          <div class="space-y-2">
            <div
              v-for="ut in ungradedTasks"
              :key="'ut-'+ut.id_tugas"
              class="flex items-center justify-between gap-3 p-2.5 rounded-xl bg-[#ffffff] border border-slate-200"
            >
              <div class="min-w-0">
                <div class="text-xs font-bold text-slate-900 truncate">
                  <span v-if="ut.tp_kode" class="px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-600 font-mono text-[10px] mr-1">{{ ut.tp_kode }}</span>
                  {{ ut.judul }}
                </div>
                <div class="text-[11px] text-slate-500">{{ ut.nama_kelas }} • {{ ut.nama_mapel }} • <strong class="text-amber-600">{{ ut.ungraded_count }} belum dinilai</strong></div>
              </div>
              <a :href="ut.href" class="px-3 py-1.5 rounded-lg text-xs font-bold bg-indigo-600 hover:bg-indigo-500 text-white shrink-0">
                Nilai
              </a>
            </div>
          </div>
        </div>

        <!-- Sesi Inval / Pengganti yang dibuka Admin untuk guru ini hari ini -->
        <div v-if="invalSessionsToday && invalSessionsToday.length > 0" class="rounded-2xl border border-amber-500/40 bg-amber-500/10 p-4 space-y-3">
          <div class="text-xs font-black uppercase tracking-wider text-amber-300 flex items-center gap-2">
            <span>🔄</span> Tugas Guru Pengganti (Inval) Hari Ini
          </div>
          <div
            v-for="inv in invalSessionsToday"
            :key="'inv-'+inv.id"
            class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3.5 rounded-xl bg-black/30 border border-amber-500/20"
          >
            <div>
              <div class="font-bold text-sm text-slate-900">{{ inv.nama_mapel }} — {{ inv.nama_kelas }}</div>
              <div class="text-xs text-amber-200/80 mt-0.5">
                Menggantikan: {{ inv.guru_utama }} • {{ inv.jumlah_jp }} JP • Status: {{ inv.status_sesi }}
              </div>
            </div>
            <a
              :href="`/guru/sesi-kbm/${inv.id}`"
              class="px-4 py-2 rounded-xl text-xs font-bold bg-amber-500 hover:bg-amber-400 text-black text-center transition-all"
            >
              {{ inv.status_sesi === 'AKTIF' ? '🟢 Masuk Kelas Inval' : '📄 Lihat Presensi' }}
            </a>
          </div>
        </div>

        <!-- KOTAK UTAMA MODE SEDERHANA: PILIH KELAS -> PILIH MAPEL -> MASUK KELAS -->
        <div
          v-if="simpleAllocations && simpleAllocations.length > 0"
          class="rounded-2xl border border-indigo-500/30 p-5 sm:p-6 space-y-5 shadow-lg shadow-indigo-500/5"
          style="background: var(--card)"
        >
          <div class="flex items-start justify-between gap-3">
            <div>
              <div class="text-xs font-black uppercase tracking-wider text-indigo-400">🏫 Masuk Kelas Mengajar</div>
              <p class="text-xs text-slate-600 mt-0.5">
                Pilih kelas yang Anda masuki lalu pilih mata pelajaran yang sudah dipetakan untuk kelas tersebut.
              </p>
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <!-- Step 1: Pilih Kelas (Hanya kelas yang memang diajar guru ini) -->
            <div>
              <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                1. Pilih Kelas yang Diajar ({{ mySimpleClasses.length }} Kelas)
              </label>
              <select
                v-model="selectedSimpleKelasId"
                @change="onSelectSimpleKelas"
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-4 py-3 text-sm font-bold text-slate-900 outline-none focus:border-indigo-500"
              >
                <option :value="null" disabled>-- Pilih Kelas --</option>
                <option v-for="cls in mySimpleClasses" :key="cls.id_kelas" :value="cls.id_kelas">
                  🏫 {{ cls.nama_kelas }} (Shift {{ cls.shift }})
                </option>
              </select>
            </div>

            <!-- Step 2: Pilih Mapel (Hanya mapel yang dipetakan untuk guru ini di kelas tersebut) -->
            <div>
              <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                2. Pilih Mata Pelajaran di Kelas Ini
              </label>
              <select
                v-model="selectedSimpleAllocId"
                :disabled="!selectedSimpleKelasId"
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-4 py-3 text-sm font-bold text-slate-900 outline-none focus:border-indigo-500 disabled:opacity-50"
              >
                <option :value="null" disabled>-- Pilih Mata Pelajaran --</option>
                <option v-for="al in subjectsForSelectedKelas" :key="al.id_class_subject" :value="al.id_class_subject">
                  📚 {{ al.nama_mapel }} ({{ al.durasi_jp }} JP){{ al.today_status === 'AKTIF' ? ' — Sedang Aktif' : al.today_status === 'SELESAI' ? ' — Selesai Hari Ini' : '' }}
                </option>
              </select>
            </div>
          </div>

          <!-- Step 3: Action Bar sesuai kelas & mapel terpilih -->
          <div v-if="selectedAllocation" class="pt-3 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="text-xs text-slate-700">
              Terpilih: <strong class="text-slate-900">{{ selectedAllocation.nama_kelas }}</strong> •
              <strong class="text-indigo-300">{{ selectedAllocation.nama_mapel }}</strong>
              <span class="ml-1.5 px-2 py-0.5 rounded bg-indigo-500/15 text-indigo-300 font-mono font-bold text-[10px]">
                {{ selectedAllocation.durasi_jp }} JP
              </span>
            </div>

            <div class="w-full sm:w-auto">
              <div
                v-if="selectedAllocation.is_inval_other"
                class="px-4 py-2.5 rounded-xl bg-amber-500/10 border border-amber-500/20 text-amber-300 text-xs font-bold text-center"
              >
                🔄 Hari ini diinval oleh {{ selectedAllocation.inval_guru_nama }}
              </div>
              <a
                v-else-if="selectedAllocation.today_status === 'AKTIF'"
                :href="`/guru/sesi-kbm/${selectedAllocation.today_session_id}`"
                class="w-full sm:w-auto flex items-center justify-center gap-2 px-6 py-3 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-500 transition-colors shadow-lg shadow-emerald-600/20"
              >
                🟢 Lanjutkan Absensi &amp; Jurnal
              </a>
              <a
                v-else-if="selectedAllocation.today_status === 'SELESAI'"
                :href="`/guru/sesi-kbm/${selectedAllocation.today_session_id}`"
                class="w-full sm:w-auto flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl text-xs font-bold text-slate-800 bg-slate-100 hover:bg-slate-200 border border-slate-200 transition-colors"
              >
                ✓ Sudah Selesai Hari Ini • Lihat Jurnal
              </a>
              <button
                v-else
                type="button"
                @click="bukaKelasSimple(selectedAllocation)"
                :disabled="openingClassId === selectedAllocation.id_class_subject"
                class="w-full sm:w-auto flex items-center justify-center gap-2 px-6 py-3 rounded-xl text-xs font-black text-white bg-indigo-600 hover:bg-indigo-500 transition-all shadow-lg shadow-indigo-600/30 disabled:opacity-50"
              >
                ▶ {{ openingClassId === selectedAllocation.id_class_subject ? 'Membuka Kelas...' : `Masuk & Buka Kelas (${selectedAllocation.durasi_jp} JP)` }}
              </button>
            </div>
          </div>
        </div>

        <!-- Sesi yang Sedang Aktif / Sudah Dibuka Hari Ini + Tombol Lihat Semua Kelas -->
        <div v-if="todayOpenedAllocations.length > 0" class="space-y-2.5">
          <div class="text-xs font-bold uppercase tracking-wider text-emerald-400">
            📌 Kelas yang Sudah Dibuka Hari Ini ({{ todayOpenedAllocations.length }})
          </div>
          <div
            v-for="item in todayOpenedAllocations"
            :key="'today-' + item.id_class_subject"
            class="rounded-2xl border p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
            :class="item.today_status === 'AKTIF' ? 'border-emerald-500/40 bg-emerald-500/5' : 'border-slate-200 bg-white/[0.02]'"
          >
            <div>
              <div class="flex items-center gap-2">
                <span class="font-bold text-sm text-slate-900">🏫 {{ item.nama_kelas }} — {{ item.nama_mapel }}</span>
                <span class="text-[10px] px-2 py-0.5 rounded-full font-bold"
                  :class="item.today_status === 'AKTIF' ? 'bg-emerald-500/20 text-emerald-300' : 'bg-sky-500/15 text-sky-300'">
                  {{ item.today_status === 'AKTIF' ? '🟢 SEDANG AKTIF' : '✓ SELESAI' }}
                </span>
              </div>
              <div class="text-[11px] text-slate-600 mt-0.5">{{ item.durasi_jp }} JP • Shift {{ item.shift }}</div>
            </div>
            <a
              v-if="item.today_session_id && !item.is_inval_other"
              :href="`/guru/sesi-kbm/${item.today_session_id}`"
              class="px-4 py-2 rounded-xl text-xs font-bold text-center"
              :class="item.today_status === 'AKTIF' ? 'bg-emerald-600 hover:bg-emerald-500 text-white' : 'bg-slate-100 hover:bg-slate-100 text-slate-700 border border-slate-200'"
            >
              {{ item.today_status === 'AKTIF' ? 'Lanjutkan Kelas' : 'Lihat Jurnal' }}
            </a>
          </div>
        </div>

        <div v-if="simpleAllocations && simpleAllocations.length > 0" class="pt-1">
          <button
            type="button"
            @click="showAllSimpleCards = !showAllSimpleCards"
            class="text-xs font-bold text-slate-600 hover:text-indigo-300 transition-colors"
          >
            {{ showAllSimpleCards ? '▴ Sembunyikan daftar seluruh kelas saya' : `▾ Lihat daftar seluruh kelas & mapel saya (${simpleAllocations.length} alokasi)` }}
          </button>
        </div>

        <!-- Daftar Alokasi Kelas & Mapel (Opsional dibuka jika ingin lihat semua kartu) -->
        <template v-if="showAllSimpleCards">
          <div
            v-for="item in (simpleAllocations || [])"
            :key="item.id_class_subject"
            class="rounded-2xl border p-5 transition-all"
            :class="item.today_status === 'AKTIF'
              ? 'border-emerald-500/50 bg-emerald-500/5 shadow-lg shadow-emerald-500/10'
              : item.today_status === 'SELESAI'
                ? 'border-slate-200 bg-slate-100 opacity-80'
                : 'border-slate-200 hover:border-indigo-500/40'"
            style="background: var(--card)"
          >
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
              <div>
                <div class="flex flex-wrap items-center gap-2 mb-1.5">
                  <h3 class="font-black text-base text-slate-900">{{ item.nama_mapel }}</h3>
                  <span class="px-2 py-0.5 rounded bg-indigo-500/15 text-indigo-300 border border-indigo-500/25 text-[10px] font-bold">
                    {{ item.durasi_jp }} JP / Sesi
                  </span>
                  <span
                    v-if="item.today_status === 'AKTIF' && !item.is_inval_other"
                    class="px-2 py-0.5 rounded-full bg-emerald-500/20 text-emerald-400 text-[10px] font-bold animate-pulse"
                  >
                    🟢 SEDANG AKTIF
                  </span>
                  <span
                    v-else-if="item.today_status === 'SELESAI' && !item.is_inval_other"
                    class="px-2 py-0.5 rounded-full bg-sky-500/15 text-sky-300 text-[10px] font-bold"
                  >
                    ✓ SELESAI HARI INI
                  </span>
                </div>
                <div class="flex flex-wrap items-center gap-3 text-xs text-slate-600">
                  <span class="font-semibold text-slate-800">🏫 Kelas {{ item.nama_kelas }}</span>
                  <span>• Shift {{ item.shift }}</span>
                </div>
              </div>

              <div class="w-full sm:w-auto flex-shrink-0">
                <div
                  v-if="item.is_inval_other"
                  class="px-4 py-2.5 rounded-xl bg-amber-500/10 border border-amber-500/20 text-amber-300 text-xs font-bold text-center"
                >
                  🔄 Diinval oleh {{ item.inval_guru_nama }}
                </div>
                <a
                  v-else-if="item.today_status === 'AKTIF'"
                  :href="`/guru/sesi-kbm/${item.today_session_id}`"
                  class="w-full sm:w-auto flex items-center justify-center gap-2 px-5 py-3 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-500 transition-colors shadow-lg shadow-emerald-600/20"
                >
                  🟢 Lanjutkan Absensi &amp; Jurnal
                </a>
                <a
                  v-else-if="item.today_status === 'SELESAI'"
                  :href="`/guru/sesi-kbm/${item.today_session_id}`"
                  class="w-full sm:w-auto flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-100 border border-slate-200 transition-colors"
                >
                  ✓ Selesai • Lihat Jurnal
                </a>
                <button
                  v-else
                  type="button"
                  @click="bukaKelasSimple(item)"
                  :disabled="openingClassId === item.id_class_subject"
                  class="w-full sm:w-auto flex items-center justify-center gap-2 px-5 py-3 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-500 transition-all shadow-lg shadow-indigo-600/30 hover:-translate-y-0.5 disabled:opacity-50"
                >
                  ▶ {{ openingClassId === item.id_class_subject ? 'Membuka...' : `Buka Kelas (${item.durasi_jp} JP)` }}
                </button>
              </div>
            </div>
          </div>
        </template>

        <div v-if="!simpleAllocations || simpleAllocations.length === 0" class="rounded-2xl border border-slate-200 p-10 text-center text-slate-500" style="background: var(--card)">
          <div class="text-4xl mb-3">📚</div>
          <div class="font-semibold text-slate-900">Belum ada kelas &amp; mata pelajaran yang ditugaskan</div>
          <div class="text-xs mt-1">Hubungi Admin untuk mengatur Guru Utama di menu Alokasi Mapel Kelas.</div>
        </div>
      </div>

      <!-- LEFT: Mode Pro Jadwal Hari Ini (2/3) -->
      <div v-else class="col-span-1 lg:col-span-2 space-y-4">

        <!-- Header -->
        <div class="flex items-center justify-between">
          <div>
            <h2 class="text-base font-bold">Jadwal Hari Ini</h2>
            <p class="text-xs text-slate-500">{{ todayLabel }}</p>
          </div>
          <div class="flex items-center gap-3">
            <a v-if="isPiketToday" href="/guru/tugas-piket" class="flex items-center gap-2 px-4 py-1.5 rounded-lg text-xs font-bold text-white bg-gradient-to-r from-red-600 to-red-500 hover:from-red-500 hover:to-red-400 transition-all shadow-[0_0_15px_rgba(220,38,38,0.3)] animate-pulse hover:animate-none">
              👮 Laksanakan Tugas Piket
            </a>
            <div class="flex items-center gap-1.5 bg-indigo-500/10 border border-indigo-500/20 px-3 py-1.5 rounded-full text-xs font-semibold text-indigo-400">
              {{ jadwalList.length }} sesi mengajar
            </div>
          </div>
        </div>

        <!-- LAYAR SELFIE CHECK-IN (Tampil jika ada sesi SCANNING yang aktif) -->
        <div v-if="activePendingSession" class="rounded-2xl border-2 border-indigo-500 bg-indigo-900/20 p-8 flex flex-col items-center justify-center text-center space-y-4 shadow-[0_0_40px_rgba(79,70,229,0.2)]">
          <div class="w-16 h-16 rounded-full bg-indigo-500/20 flex items-center justify-center text-3xl mb-2 animate-bounce">
            📸
          </div>
          <h3 class="text-xl font-black text-slate-900 uppercase tracking-wider">SELFIE CHECK-IN DIPERLUKAN</h3>
          <p class="text-xs text-indigo-200 max-w-md">Silakan ambil foto selfie bersama siswa di dalam kelas untuk memulai dan mengaktifkan sesi KBM ini.</p>
          
          <a :href="`/guru/sesi-kbm/${activePendingSession.id}`"
             class="inline-flex items-center gap-2 px-6 py-3 bg-indigo-600 hover:bg-indigo-500 text-white rounded-xl text-xs font-bold transition-all hover:scale-105 shadow-lg shadow-indigo-500/30 mt-4">
            📸 Ambil Foto Selfie Sekarang
          </a>
        </div>

        <!-- Session Cards -->
        <div v-for="sesi in jadwalList" :key="sesi.id"
             :class="[
               'relative rounded-2xl border p-4 sm:p-5 transition-all duration-200',
               sesi.isTerlewat
                 ? 'border-red-500/60 bg-red-500/5 shadow-lg shadow-red-500/10'
                 : sesi.isActive
                   ? 'border-indigo-500/50 bg-indigo-500/10 shadow-lg shadow-indigo-500/10'
                   : sesi.id === closestUpcomingSessionId
                     ? 'border-amber-500/50 bg-amber-500/5 shadow-lg shadow-amber-500/5'
                     : sesi.status === 'SELESAI'
                       ? 'border-slate-200 bg-slate-100 opacity-60'
                       : 'border-slate-200 hover:border-slate-200'
             ]"
             style="background: var(--card)">

          <!-- Top Status Bar (Only on Mobile, Hidden on Desktop) -->
          <div class="flex sm:hidden items-center justify-between mb-3 pb-2 border-b border-slate-200">
            <span :class="statusBadge(sesi.statusGuru)">{{ sesi.statusGuru }}</span>
            <div v-if="sesi.isTerlewat" class="flex items-center gap-1 text-[10px] font-bold text-red-400 animate-pulse">
              <span class="w-1.5 h-1.5 rounded-full bg-red-400"></span>
              TERLEWAT
            </div>
            <div v-else-if="sesi.isActive" class="flex items-center gap-1 text-[10px] font-semibold text-indigo-400">
              <span class="w-1.5 h-1.5 rounded-full bg-indigo-400 animate-pulse"></span>
              SLOT AKTIF
            </div>
            <div v-else-if="sesi.id === closestUpcomingSessionId" class="flex items-center gap-1 text-[10px] font-semibold text-amber-400">
              <span class="w-1.5 h-1.5 rounded-full bg-amber-400 animate-pulse"></span>
              SESI BERIKUTNYA
            </div>
          </div>

          <!-- Desktop Badges (Hidden on Mobile) -->
          <div v-if="sesi.isTerlewat"
               class="hidden sm:flex absolute top-4 right-4 items-center gap-2 text-xs font-bold text-red-400 animate-pulse">
            <span class="w-2 h-2 rounded-full bg-red-400"></span>
            SESI TERLEWAT
          </div>
          <div v-else-if="sesi.isActive"
               class="hidden sm:flex absolute top-4 right-4 items-center gap-2 text-xs font-semibold text-indigo-400">
            <span class="w-2 h-2 rounded-full bg-indigo-400 animate-pulse"></span>
            SLOT AKTIF SEKARANG
          </div>
          <div v-else-if="sesi.id === closestUpcomingSessionId"
               class="hidden sm:flex absolute top-4 right-4 items-center gap-2 text-xs font-semibold text-amber-400">
            <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse"></span>
            SESI BERIKUTNYA
          </div>

          <!-- Layout: Flex Row on Desktop, Stack/Column on Mobile -->
          <div class="flex flex-col sm:flex-row sm:items-start gap-4">
            
            <!-- Time block -->
            <div class="flex items-center sm:items-start sm:flex-col gap-3 sm:gap-1 sm:w-16 flex-shrink-0">
              <div class="text-center w-16 sm:w-auto bg-slate-100 sm:bg-transparent p-2 sm:p-0 rounded-lg">
                <div class="text-base sm:text-lg font-black text-slate-900 font-mono">{{ sesi.jamMulai }}</div>
                <div class="text-[9px] sm:text-[10px] text-slate-500 sm:text-slate-600 mt-0.5">JP {{ sesi.jamKe }}</div>
                <div class="text-xs text-slate-500 sm:text-slate-600 font-mono">{{ sesi.jamSelesai }}</div>
              </div>
            </div>

            <!-- Vertical Divider (Hidden on Mobile) -->
            <div class="hidden sm:block w-px self-stretch bg-slate-100"></div>

            <!-- Session info -->
            <div class="flex-1 min-w-0">
              <div class="flex items-center gap-2 mb-1.5">
                <h3 class="font-black text-base sm:text-sm text-slate-900 tracking-tight">{{ sesi.mapel }}</h3>
                <span :class="statusBadge(sesi.statusGuru)" class="hidden sm:inline-block">{{ sesi.statusGuru }}</span>
              </div>
              
              <!-- Session meta grid: 2 cols on mobile, flex row on desktop -->
              <div class="grid grid-cols-2 gap-y-2 gap-x-4 sm:flex sm:items-center sm:gap-3 text-xs text-slate-600 sm:text-slate-500">
                <span class="col-span-2 sm:col-span-1 self-start">
                  <span class="px-2 py-0.5 rounded text-[10px] font-bold animate-pulse"
                        :class="(sesi.shift || 'PAGI').toUpperCase() === 'PAGI' 
                          ? 'bg-orange-500/10 text-orange-400 border border-orange-500/20' 
                          : 'bg-blue-500/10 text-blue-400 border border-blue-500/20'">
                    Shift {{ (sesi.shift || 'PAGI').toUpperCase() }}
                  </span>
                </span>
                <span class="flex items-center gap-1 font-semibold text-slate-700 sm:text-slate-500">🏫 {{ sesi.kelas }}</span>
                <span class="flex items-center gap-1">📍 Ruang {{ sesi.ruang }}</span>
                <span class="flex items-center gap-1 col-span-2 sm:col-span-1">⏱ {{ sesi.durasiJP }} JP ({{ sesi.durasiMenit }} menit)</span>
              </div>

              <!-- Terlewat warning bar -->
              <div v-if="sesi.isTerlewat" class="mt-3 flex items-start gap-2 px-3 py-2 rounded-xl bg-red-500/10 border border-red-500/20">
                <span class="text-red-400 text-sm mt-0.5">⚠️</span>
                <span class="text-[11px] font-bold text-red-400 leading-snug">Check-in terlewat! Batas maksimal check-in adalah 20 menit setelah sesi dimulai.</span>
              </div>

              <!-- Student counter (if active) -->
              <div v-else-if="sesi.status === 'AKTIF' || sesi.status === 'PENDING_AKTIF'"
                   class="mt-3 flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-3 bg-black/10 p-2.5 sm:p-0 rounded-xl sm:bg-transparent">
                <div class="text-xs text-slate-600">
                  Siswa hadir: <span class="font-bold text-slate-900">{{ sesi.siswaHadir }}/{{ sesi.siswaTotal }}</span>
                </div>
                <div class="flex-1 h-1.5 rounded-full bg-slate-100">
                  <div class="h-1.5 rounded-full bg-green-500 transition-all"
                       :style="`width:${(sesi.siswaHadir/sesi.siswaTotal)*100}%`"></div>
                </div>
              </div>
            </div>

            <!-- Action button block: Full width on Mobile, Auto on Desktop -->
            <div class="w-full sm:w-auto flex-shrink-0 mt-2 sm:mt-0 pt-2 sm:pt-0 border-t border-slate-200 sm:border-0">

              <!-- TERLEWAT -->
              <div v-if="sesi.isTerlewat"
                   class="w-full sm:w-auto text-center px-4 py-2.5 rounded-xl text-xs font-bold text-red-400 bg-red-500/10 border border-red-500/20">
                ⚠️ Terlewat
              </div>

              <!-- MULAI SESI -->
              <button
                v-else-if="sesi.isActive && sesi.status === 'PENDING'"
                @click="mulaiSesi(sesi)"
                class="relative overflow-hidden w-full sm:w-auto flex items-center justify-center gap-2 px-5 py-3.5 sm:py-3 rounded-xl text-sm font-bold text-slate-900 transition-all hover:-translate-y-0.5"
                style="background: linear-gradient(135deg, #4F46E5, #7C3AED); box-shadow: 0 0 15px rgba(79,70,229,0.4);">
                <span class="relative z-10">▶ Mulai Sesi KBM</span>
                <!-- Shimmer -->
                <div class="absolute inset-0 -skew-x-12 bg-gradient-to-r from-transparent via-white/20 to-transparent translate-x-full animate-[shimmer_2s_infinite]"></div>
              </button>

              <!-- AMBIL SELFIE CHECK-IN (SCANNING) -->
              <a
                v-else-if="sesi.status === 'SCANNING'"
                :href="`/guru/sesi-kbm/${sesi.id}`"
                class="w-full sm:w-auto flex items-center justify-center gap-2 px-5 py-3 rounded-xl text-sm font-bold text-white bg-indigo-600 hover:bg-indigo-500 transition-colors">
                📸 Selfie Check-in
              </a>

              <!-- LIHAT ABSENSI -->
              <a
                v-else-if="sesi.status === 'AKTIF' || sesi.status === 'PENDING_AKTIF'"
                :href="`/guru/sesi-kbm/${sesi.id}`"
                class="w-full sm:w-auto flex items-center justify-center gap-2 px-5 py-3 rounded-xl text-sm font-bold text-white bg-green-600 hover:bg-green-500 transition-colors">
                📋 Lihat Absensi
              </a>

              <!-- SELESAI -->
              <div v-else-if="sesi.statusSesi === 'SELESAI'"
                   class="w-full sm:w-auto text-center px-4 py-2.5 rounded-xl text-xs font-semibold text-slate-500 bg-slate-100 border border-slate-200">
                ✓ Selesai
              </div>

              <!-- PENDING / BELUM AKTIF -->
              <div v-else
                   class="w-full sm:w-auto text-center px-4 py-2.5 rounded-xl text-xs font-semibold text-slate-500 bg-slate-100 border border-slate-200">
                <span v-if="sesi.id === closestUpcomingSessionId" class="text-amber-400 font-bold">
                  ⏳ {{ getCountdownText(sesi) }}
                </span>
                <span v-else>
                  ⏳ Menunggu Jam
                </span>
              </div>

            </div>
          </div>
        </div>

        <!-- Empty state -->
        <div v-if="jadwalList.length === 0"
             class="rounded-2xl border border-slate-200 p-10 text-center text-slate-500">
          <div class="text-4xl mb-3">📅</div>
          <div class="font-semibold">Tidak ada jadwal mengajar hari ini</div>
          <div class="text-sm mt-1">Nikmati hari Anda! 🎉</div>
        </div>

      </div>

      <!-- RIGHT: Stats sidebar (1/3) -->
      <div class="space-y-4">

        <!-- Mini stat cards -->
        <div v-if="isSimpleMode" class="rounded-2xl border border-slate-200 p-5 space-y-4" style="background: var(--card)">
          <div class="text-sm font-bold">Realisasi Mengajar Bulan Ini</div>
          <div class="grid grid-cols-3 gap-3">
            <div class="text-center p-2 rounded-xl bg-slate-100">
              <div class="text-2xl font-black text-emerald-400">{{ simpleStats?.pertemuan_bulan_ini ?? 0 }}</div>
              <div class="text-[10px] text-slate-600 mt-0.5">Pertemuan</div>
            </div>
            <div class="text-center p-2 rounded-xl bg-slate-100">
              <div class="text-2xl font-black text-indigo-400">{{ simpleStats?.jp_bulan_ini ?? 0 }}</div>
              <div class="text-[10px] text-slate-600 mt-0.5">Total JP</div>
            </div>
            <div class="text-center p-2 rounded-xl bg-slate-100">
              <div class="text-2xl font-black text-amber-400">{{ simpleStats?.target_jp_mingguan ?? 0 }}</div>
              <div class="text-[10px] text-slate-600 mt-0.5">Target JP/Mgg</div>
            </div>
          </div>
          <div class="text-[11px] text-slate-500 text-center">
            Dihitung berdasarkan sesi kelas yang dibuka &amp; dijalankan.
          </div>
        </div>

        <div v-else class="rounded-2xl border border-slate-200 p-5 space-y-4" style="background: var(--card)">
          <div class="text-sm font-bold">Kehadiran Bulan Ini</div>
          <div class="grid grid-cols-3 gap-3">
            <div class="text-center">
              <div class="text-2xl font-black text-green-400">{{ myStats.hadir }}</div>
              <div class="text-[10px] text-slate-600 mt-0.5">Hadir</div>
            </div>
            <div class="text-center">
              <div class="text-2xl font-black text-yellow-400">{{ myStats.terlambat }}</div>
              <div class="text-[10px] text-slate-600 mt-0.5">Terlambat</div>
            </div>
            <div class="text-center">
              <div class="text-2xl font-black text-red-400">{{ myStats.alpa }}</div>
              <div class="text-[10px] text-slate-600 mt-0.5">Alpa</div>
            </div>
          </div>
          <div class="h-1.5 rounded-full bg-slate-100 overflow-hidden">
            <div class="h-full flex">
              <div class="bg-green-500 transition-all" :style="`width:${myStats.pctHadir}%`"></div>
              <div class="bg-yellow-500 transition-all" :style="`width:${myStats.pctTerlambat}%`"></div>
              <div class="bg-red-500 transition-all" :style="`width:${myStats.pctAlpa}%`"></div>
            </div>
          </div>
          <div class="text-xs text-slate-500 text-center">{{ myStats.pctHadir }}% tingkat kehadiran</div>
        </div>

        <!-- Mapel yang diampu -->
        <div class="rounded-2xl border border-slate-200 p-5" style="background: var(--card)">
          <div class="text-sm font-bold mb-3">Mapel Diampu</div>
          <div class="space-y-2">
            <div v-for="mapel in mapelDiampu" :key="mapel.nama"
                 class="flex items-center justify-between py-2 border-b border-slate-200 last:border-0">
              <div>
                <div class="text-xs font-semibold">{{ mapel.nama }}</div>
                <div class="text-[10px] text-slate-600">{{ mapel.kelas }}</div>
              </div>
              <div class="text-[10px] font-semibold text-indigo-400">{{ mapel.jp }} JP/mgg</div>
            </div>
          </div>
        </div>

        <!-- Quick links -->
        <div class="rounded-2xl border border-slate-200 p-5" style="background: var(--card)">
          <div class="text-sm font-bold mb-3">Menu Cepat</div>
          <div class="space-y-1.5">
            <a v-for="link in quickLinks" :key="link.label"
               :href="link.href"
               class="flex items-center gap-3 p-2.5 rounded-xl hover:bg-slate-100 transition-colors cursor-pointer text-slate-600 hover:text-slate-900">
              <span class="text-base">{{ link.icon }}</span>
              <span class="text-xs font-medium">{{ link.label }}</span>
              <span class="ml-auto text-slate-700">→</span>
            </a>
          </div>
        </div>

      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { Head, router, usePage } from '@inertiajs/vue3';
import { ref, computed, onMounted, onUnmounted } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({ 
  sessions: Array,
  jadwal: Array,
  hariIni: String,
  mapelDiampu: Array,
  isPiketToday: Boolean,
  operationMode: String,
  simpleAllocations: Array,
  invalSessionsToday: Array,
  activeSessionsToday: Array,
  ungradedTasks: Array,
  simpleStats: Object,
});

const page = usePage();
const isSimpleMode = computed(() => (props.operationMode || page.props.app?.settings?.operation_mode) === 'SIMPLE');
const openingClassId = ref(null);
const showAllSimpleCards = ref(false);

// Daftar unik kelas yang memang diajar oleh guru ini
const mySimpleClasses = computed(() => {
  const map = new Map();
  (props.simpleAllocations || []).forEach((al) => {
    if (!map.has(al.id_kelas)) {
      map.set(al.id_kelas, {
        id_kelas: al.id_kelas,
        nama_kelas: al.nama_kelas,
        shift: al.shift,
      });
    }
  });
  return Array.from(map.values());
});

const selectedSimpleKelasId = ref(mySimpleClasses.value[0]?.id_kelas ?? null);

const subjectsForSelectedKelas = computed(() => {
  if (!selectedSimpleKelasId.value) return [];
  return (props.simpleAllocations || []).filter((al) => al.id_kelas === selectedSimpleKelasId.value);
});

const selectedSimpleAllocId = ref(subjectsForSelectedKelas.value[0]?.id_class_subject ?? null);

const onSelectSimpleKelas = () => {
  const subs = subjectsForSelectedKelas.value;
  selectedSimpleAllocId.value = subs.length > 0 ? subs[0].id_class_subject : null;
};

const selectedAllocation = computed(() => {
  if (!selectedSimpleAllocId.value) return null;
  return (props.simpleAllocations || []).find((al) => al.id_class_subject === selectedSimpleAllocId.value) || null;
});

const todayOpenedAllocations = computed(() => {
  return (props.simpleAllocations || []).filter((al) => al.today_status === 'AKTIF' || al.today_status === 'SELESAI');
});

const bukaKelasSimple = (item) => {
  openingClassId.value = item.id_class_subject;
  router.post('/guru/sesi-kbm/buka-kelas', {
    id_class_subject: item.id_class_subject,
  }, {
    onFinish: () => { openingClassId.value = null; },
  });
};

// Live clock aligned with simulated server time
const now = ref(new Date());
let clockInterval = null;

onMounted(() => {
  if (page.props.app?.current_time) {
    now.value = new Date(page.props.app.current_time);
  }
  
  clockInterval = setInterval(() => {
    now.value = new Date(now.value.getTime() + 1000);
  }, 1000);
});

onUnmounted(() => {
  if (clockInterval) clearInterval(clockInterval);
});

const currentTime = computed(() =>
  now.value.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' })
);

const closestUpcomingSessionId = computed(() => {
  if (!props.jadwal || props.jadwal.length === 0) return null;
  
  let minDiff = Infinity;
  let closestId = null;
  
  const currentMs = now.value.getTime();
  const todayPrefix = now.value.toDateString();
  
  props.jadwal.forEach((sesi) => {
    // Check pending session using raw props data
    if (sesi.status_sesi === 'PENDING' && !sesi.is_active) {
      if (sesi.jamMulai && sesi.jamMulai !== '-') {
        const timeStr = `${todayPrefix} ${sesi.jamMulai}`;
        const targetMs = new Date(timeStr).getTime();
        const diff = targetMs - currentMs;
        if (diff > 0 && diff < minDiff) {
          minDiff = diff;
          closestId = sesi.id;
        }
      }
    }
  });
  
  return closestId;
});

const getCountdownText = (sesi) => {
  if (!sesi || sesi.id !== closestUpcomingSessionId.value) return '';
  if (!sesi.jamMulai || sesi.jamMulai === '-') return '';
  
  const todayPrefix = now.value.toDateString();
  const targetMs = new Date(`${todayPrefix} ${sesi.jamMulai}`).getTime();
  const diffMs = targetMs - now.value.getTime();
  
  if (diffMs <= 0) return 'Segera dimulai';
  
  const totalSecs = Math.floor(diffMs / 1000);
  const hours = Math.floor(totalSecs / 3600);
  const minutes = Math.floor((totalSecs % 3600) / 60);
  const seconds = totalSecs % 60;
  
  if (hours > 0) {
    return `Mulai dalam ${hours}j ${minutes}m ${seconds}s`;
  }
  if (minutes > 0) {
    return `Mulai dalam ${minutes}m ${seconds}s`;
  }
  return `Mulai dalam ${seconds}s`;
};

const greeting = computed(() => {
  const h = now.value.getHours();
  if (h < 11) return 'Pagi';
  if (h < 15) return 'Siang';
  if (h < 18) return 'Sore';
  return 'Malam';
});

const todayLabel = computed(() =>
  now.value.toLocaleDateString('id-ID', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' })
);

const navigation = [
  {
    label: 'KBM (Kegiatan Belajar Mengajar)',
    items: [
      { href: '/guru/dashboard', icon: '📊', label: 'Dashboard' },
      { href: '/guru/jadwal', icon: '📅', label: 'Jadwal Mengajar' },
      { href: '/guru/riwayat-jurnal', icon: '📜', label: 'Riwayat Jurnal Mengajar' },
      { href: '/guru/materi', icon: '📁', label: 'Materi Pembelajaran' },
    ],
  },
  {
    label: 'Evaluasi & Penilaian',
    items: [
      { href: '/guru/pemetaan-materi', icon: '🗺️', label: 'Pemetaan Materi' },
      { href: '/guru/bank-soal', icon: '📝', label: 'Bank Soal & Ujian Live' },
      { href: '/guru/nilai-sumatif', icon: '📊', label: 'Nilai Sumatif' },
      { href: '/guru/nilai-akhir', icon: '📋', label: 'Nilai Akhir' },
      { href: '/guru/rapor-preview', icon: '📑', label: 'Rapor Preview' },
    ],
  },
];

// Data jadwal dari database
const jadwalList = computed(() => {
  if (!props.jadwal) return [];
  const mapped = props.jadwal.map((j) => {
    return {
      ...j,
      isActive: j.is_active,
      isTerlewat: j.is_terlewat ?? false,
      status: j.status_sesi,
      statusSesi: j.status_sesi,
      jamMulai: j.jamMulai,
      jamSelesai: j.jamSelesai,
      durasiJP: 1,
      durasiMenit: 45,
      siswaHadir: 0,
      siswaTotal: 36,
    };
  });

  return mapped.sort((a, b) => {
    const aHighlighted = a.isActive || (closestUpcomingSessionId.value && a.id === closestUpcomingSessionId.value);
    const bHighlighted = b.isActive || (closestUpcomingSessionId.value && b.id === closestUpcomingSessionId.value);

    if (aHighlighted && !bHighlighted) return -1;
    if (!aHighlighted && bHighlighted) return 1;

    // Compare shift (PAGI first, then SIANG)
    const aShift = (a.shift || 'PAGI').toUpperCase();
    const bShift = (b.shift || 'PAGI').toUpperCase();

    if (aShift !== bShift) {
      return aShift === 'PAGI' ? -1 : 1;
    }

    // Compare jam_ke
    return a.jam_ke - b.jam_ke;
  });
});

// Sesi aktif yang memerlukan selfie check-in
const activePendingSession = computed(() => {
  return props.jadwal?.find(j => j.status_sesi === 'SCANNING' && j.is_active);
});

const myStats = ref({ hadir: 24, terlambat: 3, alpa: 1, pctHadir: 86, pctTerlambat: 11, pctAlpa: 3 });

const mapelDiampu = computed(() => {
  if (props.mapelDiampu && props.mapelDiampu.length > 0) {
    return props.mapelDiampu;
  }
  return [
    { nama: 'Dasar-Dasar Jaringan', kelas: 'XII TKJ 1 & 2', jp: 4 },
    { nama: 'Administrasi Sistem Jaringan', kelas: 'XII TKJ 2', jp: 4 },
    { nama: 'Keamanan Jaringan', kelas: 'XI TKJ 1', jp: 2 },
  ];
});

const quickLinks = [
  { href: '/guru/perangkat-pembelajaran', icon: '🧭', label: 'Perangkat, Materi & Tugas' },
  { href: '/guru/nilai-akhir', icon: '📊', label: 'Kelola Nilai & Rapor' },
  { href: '/guru/bank-soal', icon: '📝', label: 'Bank Soal & Ujian Live' },
  { href: '/guru/rapor-preview', icon: '📄', label: 'Preview Rapor' },
];

const statusBadge = (s) => ({
  'HADIR':     'badge-hadir',
  'AKTIF':     'badge-aktif',
  'TERLAMBAT': 'badge-terlambat',
  'PENDING':   'badge-pending',
  'ALPA':      'badge-alpa',
}[s] || 'badge-pending');

const mulaiSesi = (sesi) => {
  router.post(`/guru/sesi-kbm/${sesi.id}/mulai`, {}, {
    onSuccess: () => router.visit(`/guru/sesi-kbm/${sesi.id}`),
  });
};
</script>

<style scoped>
@keyframes shimmer {
  0% { transform: skewX(-12deg) translateX(-200%); }
  100% { transform: skewX(-12deg) translateX(200%); }
}
</style>
