<template>
  <Head title="Dashboard Guru" />

  <AppLayout
    title="Mengajar Hari Ini"
    :subtitle="`Selamat ${greeting}, ${$page.props.auth?.user?.name}`"
  >
    <template #topbar-actions>
      <span class="hidden sm:inline-flex items-center gap-1.5 text-sm text-slate-600 font-mono tabular-nums">
        <NavIcon name="clock" :size="15" class="text-indigo-500" />
        {{ currentTime }}
      </span>
    </template>

    <div class="space-y-6 max-w-6xl">
      <!-- 1. SATU AKSI UTAMA PALING ATAS -->
      <section
        class="rounded-2xl border border-slate-200 p-5 sm:p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4"
        style="background: var(--card)"
      >
        <div class="space-y-1 min-w-0">
          <div class="text-sm font-semibold text-indigo-600 flex items-center gap-2">
            <NavIcon name="calendar" :size="16" />
            <span>{{ todayLabel }}</span>
          </div>
          <h2 class="text-lg sm:text-xl font-extrabold text-slate-900 leading-snug">
            <template v-if="primaryActiveSession">
              Anda punya sesi kelas yang sedang berjalan
            </template>
            <template v-else-if="isSimpleMode">
              Siap mulai mengajar hari ini?
            </template>
            <template v-else>
              Pantau dan mulai jadwal mengajar hari ini
            </template>
          </h2>
          <p class="text-sm text-slate-600 leading-relaxed">
            <template v-if="primaryActiveSession">
              {{ primaryActiveSession.nama_mapel }} — {{ primaryActiveSession.nama_kelas }} (dimulai pukul {{ primaryActiveSession.waktu_mulai }}).
            </template>
            <template v-else-if="isSimpleMode">
              Pilih kelas dan mata pelajaran Anda di bawah, lalu buka sesi absensi dan jurnal KBM.
            </template>
            <template v-else>
              {{ jadwalList.length }} sesi terjadwal hari ini. Mulai sesi saat jam pelajaran Anda tiba.
            </template>
          </p>
        </div>

        <div class="w-full sm:w-auto flex-shrink-0">
          <!-- Satu-satunya CTA solid mencolok di halaman utama -->
          <a
            v-if="primaryActiveSession"
            :href="`/guru/sesi-kbm/${primaryActiveSession.id}`"
            class="w-full sm:w-auto min-h-[48px] px-6 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-bold inline-flex items-center justify-center gap-2 transition-colors shadow-sm"
          >
            <NavIcon name="bolt" :size="18" />
            <span>Lanjutkan Mengajar Hari Ini</span>
          </a>
          <a
            v-else-if="!isSimpleMode && activePendingSession"
            :href="`/guru/sesi-kbm/${activePendingSession.id}`"
            class="w-full sm:w-auto min-h-[48px] px-6 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-bold inline-flex items-center justify-center gap-2 transition-colors shadow-sm"
          >
            <NavIcon name="camera" :size="18" />
            <span>Mulai Mengajar (Check-In Selfie)</span>
          </a>
          <button
            v-else-if="isSimpleMode && simpleAllocations && simpleAllocations.length > 0"
            type="button"
            @click="handleHeroPrimaryAction"
            class="w-full sm:w-auto min-h-[48px] px-6 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-bold inline-flex items-center justify-center gap-2 transition-colors shadow-sm cursor-pointer"
          >
            <NavIcon name="teachers" :size="18" />
            <span>Mulai Mengajar Hari Ini</span>
          </button>
          <a
            v-else-if="nextActionableProSession"
            :href="`/guru/sesi-kbm/${nextActionableProSession.id}`"
            class="w-full sm:w-auto min-h-[48px] px-6 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-bold inline-flex items-center justify-center gap-2 transition-colors shadow-sm"
          >
            <NavIcon name="teachers" :size="18" />
            <span>Mulai Mengajar Hari Ini</span>
          </a>
          <a
            v-else
            href="/guru/perangkat-pembelajaran"
            class="w-full sm:w-auto min-h-[48px] px-6 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-bold inline-flex items-center justify-center gap-2 transition-colors shadow-sm"
          >
            <NavIcon name="compass" :size="18" />
            <span>Siapkan Materi &amp; Tugas</span>
          </a>
        </div>
      </section>

      <!-- 2. RINGKASAN PERLU TINDAKAN (Notifikasi Urgen, hanya muncul jika ada item) -->
      <section
        v-if="hasUrgentItems"
        class="rounded-2xl border border-amber-400/50 bg-amber-500/10 p-4 sm:p-5 space-y-3"
      >
        <div class="flex items-center justify-between gap-2">
          <h3 class="text-sm font-bold text-amber-700 flex items-center gap-2">
            <NavIcon name="bell" :size="16" />
            <span>Perlu Tindakan Anda</span>
          </h3>
          <span class="text-xs font-semibold text-amber-700 tabular-nums">{{ totalUrgentCount }} hal</span>
        </div>

        <div class="space-y-2.5">
          <!-- Piket Hari Ini -->
          <div
            v-if="isPiketToday"
            class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3.5 rounded-xl bg-[#ffffff] border border-slate-200"
          >
            <div class="min-w-0">
              <div class="text-sm font-bold text-slate-900">Anda bertugas Piket Hari Ini</div>
              <p class="text-sm text-slate-600">Pantau kedisiplinan siswa &amp; status KBM hari ini.</p>
            </div>
            <a
              href="/guru/tugas-piket"
              class="min-h-[44px] px-4 py-2 rounded-xl border border-slate-300 bg-slate-100 hover:bg-slate-200 text-slate-800 text-sm font-semibold inline-flex items-center justify-center gap-1.5 shrink-0 transition-colors"
            >
              <NavIcon name="badge" :size="15" />
              <span>Buka Tugas Piket</span>
            </a>
          </div>

          <!-- Tugas Guru Pengganti (Inval) -->
          <div
            v-for="inv in invalSessionsToday"
            :key="'inv-' + inv.id"
            class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3.5 rounded-xl bg-[#ffffff] border border-slate-200"
          >
            <div class="min-w-0">
              <div class="text-sm font-bold text-slate-900">
                Kelas Pengganti (Inval): {{ inv.nama_mapel }} — {{ inv.nama_kelas }}
              </div>
              <p class="text-sm text-slate-600 tabular-nums">
                Menggantikan {{ inv.guru_utama }} • {{ inv.jumlah_jp }} JP • Status: {{ inv.status_sesi }}
              </p>
            </div>
            <a
              :href="`/guru/sesi-kbm/${inv.id}`"
              class="min-h-[44px] px-4 py-2 rounded-xl border border-slate-300 bg-slate-100 hover:bg-slate-200 text-slate-800 text-sm font-semibold inline-flex items-center justify-center shrink-0 transition-colors"
            >
              {{ inv.status_sesi === 'AKTIF' ? 'Masuk Kelas Inval' : 'Lihat Presensi' }}
            </a>
          </div>

          <!-- Kiriman Tugas Belum Dinilai -->
          <div
            v-for="ut in ungradedTasks"
            :key="'ut-' + ut.id_tugas"
            class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3.5 rounded-xl bg-[#ffffff] border border-slate-200"
          >
            <div class="min-w-0">
              <div class="text-sm font-bold text-slate-900 truncate">
                <span v-if="ut.tp_kode" class="px-2 py-0.5 rounded bg-emerald-500/15 text-emerald-700 font-mono text-xs mr-1.5">{{ ut.tp_kode }}</span>
                {{ ut.judul }}
              </div>
              <p class="text-sm text-slate-600 tabular-nums">
                {{ ut.nama_kelas }} • {{ ut.nama_mapel }} • <strong class="text-amber-700">{{ ut.ungraded_count }} kiriman menunggu nilai</strong>
              </p>
            </div>
            <a
              :href="ut.href"
              class="min-h-[44px] px-4 py-2 rounded-xl border border-slate-300 bg-slate-100 hover:bg-slate-200 text-slate-800 text-sm font-semibold inline-flex items-center justify-center shrink-0 transition-colors"
            >
              Periksa &amp; Nilai
            </a>
          </div>

          <!-- Guru Produktif Belum Ambil Elemen / CP -->
          <div
            v-for="cpGap in missingProductiveCpClaims"
            :key="'cp-gap-' + cpGap.id_kelas + '-' + cpGap.id_mapel"
            class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3.5 rounded-xl bg-[#ffffff] border border-amber-400/50"
          >
            <div class="min-w-0">
              <div class="text-sm font-bold text-slate-900">
                Belum mengambil Elemen/CP: {{ cpGap.nama_mapel }} — {{ cpGap.nama_kelas }}
              </div>
              <p class="text-sm text-slate-600">
                <template v-if="cpGap.status_reason === 'BELUM_ADA_CP_MASTER'">
                  Master Elemen/CP mapel produktif semester ini belum tersedia. Susun CP atau hubungi Admin Kurikulum.
                </template>
                <template v-else-if="cpGap.status_reason === 'SEMUA_CP_SUDAH_DIKLAIM_TIM'">
                  Seluruh Elemen/CP sudah diambil rekan tim pengajar. Koordinasikan dengan Admin jika perlu penyesuaian.
                </template>
                <template v-else>
                  Tersedia {{ cpGap.unclaimed_cp_count }} Elemen/CP yang belum diambil pada semester aktif.
                </template>
              </p>
            </div>
            <a
              :href="cpGap.href"
              class="min-h-[44px] px-4 py-2 rounded-xl border border-amber-400/50 bg-amber-500/15 hover:bg-amber-500/25 text-amber-700 text-sm font-semibold inline-flex items-center justify-center shrink-0 transition-colors"
            >
              Ambil Elemen / CP
            </a>
          </div>

          <!-- TP Belum Memiliki Materi -->
          <div
            v-for="tpSummary in missingTpMaterialsSummary"
            :key="'tp-mat-' + tpSummary.id_mapel"
            class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3.5 rounded-xl bg-[#ffffff] border border-slate-200"
          >
            <div class="min-w-0">
              <div class="text-sm font-bold text-slate-900">
                {{ tpSummary.missing_count }} TP belum punya materi — {{ tpSummary.nama_mapel }}
              </div>
              <p class="text-sm text-slate-600">
                Lengkapi materi di Perangkat Pembelajaran
                <span v-if="tpSummary.sample_tps && tpSummary.sample_tps.length > 0">
                  ({{ tpSummary.sample_tps.join(', ') }})
                </span>.
              </p>
            </div>
            <a
              :href="tpSummary.href"
              class="min-h-[44px] px-4 py-2 rounded-xl border border-slate-300 bg-slate-100 hover:bg-slate-200 text-slate-800 text-sm font-semibold inline-flex items-center justify-center shrink-0 transition-colors"
            >
              Unggah Materi
            </a>
          </div>
        </div>
      </section>

      <!-- 3. FOKUS UTAMA: KELAS & MATA PELAJARAN SAYA (Mode Sederhana) ATAU JADWAL HARI INI (Mode Pro) -->
      <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">

        <!-- Kolom Utama (2/3) -->
        <div v-if="isSimpleMode" class="col-span-1 lg:col-span-2 space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <h2 class="text-base font-bold text-slate-900">Kelas &amp; Mata Pelajaran Saya</h2>
              <p class="text-sm text-slate-600">Pilih kelas dan mata pelajaran untuk memulai absensi &amp; jurnal hari ini.</p>
            </div>
            <span class="px-3 py-1.5 rounded-full text-xs font-bold bg-emerald-500/10 border border-emerald-500/20 text-emerald-700 tabular-nums">
              {{ (simpleAllocations || []).length }} Kelas/Mapel Diampu
            </span>
          </div>

          <!-- Sesi Aktif Hari Ini -->
          <div
            v-if="activeSessionsToday && activeSessionsToday.length > 0"
            class="rounded-2xl border border-emerald-500/40 bg-emerald-500/10 p-4 space-y-3"
          >
            <div class="text-sm font-bold text-emerald-700 flex items-center gap-2">
              <NavIcon name="bolt" :size="16" />
              <span>Sesi Mengajar Sedang Berjalan Hari Ini</span>
            </div>
            <div
              v-for="act in activeSessionsToday"
              :key="'act-' + act.id"
              class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3.5 rounded-xl bg-[#ffffff] border border-emerald-500/25"
            >
              <div>
                <div class="font-bold text-sm text-slate-900">{{ act.nama_mapel }} — {{ act.nama_kelas }}</div>
                <div class="text-sm text-slate-600 mt-0.5 tabular-nums">Dimulai pukul {{ act.waktu_mulai }}</div>
              </div>
              <a
                :href="`/guru/sesi-kbm/${act.id}`"
                class="min-h-[44px] px-4 py-2 rounded-xl border border-emerald-600/30 bg-emerald-500/10 hover:bg-emerald-500/20 text-emerald-700 text-sm font-bold inline-flex items-center justify-center transition-colors shrink-0"
              >
                Buka Sesi Kelas
              </a>
            </div>
          </div>

          <!-- Kotak Masuk Kelas Mengajar -->
          <div
            v-if="simpleAllocations && simpleAllocations.length > 0"
            id="masuk-kelas-card"
            ref="masukKelasCardRef"
            tabindex="-1"
            class="rounded-2xl border border-slate-200 p-5 sm:p-6 space-y-5 outline-none focus:ring-2 focus:ring-indigo-500/40"
            style="background: var(--card)"
          >
            <div>
              <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                <NavIcon name="classes" :size="18" class="text-indigo-500" />
                <span>Masuk Kelas Mengajar</span>
              </h3>
              <p class="text-sm text-slate-600 mt-1">
                Pilih kelas yang Anda masuki lalu pilih mata pelajaran yang sesuai.
              </p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-sm font-bold text-slate-700 mb-2">
                  1. Pilih Kelas ({{ mySimpleClasses.length }} Kelas)
                </label>
                <select
                  v-model="selectedSimpleKelasId"
                  @change="onSelectSimpleKelas"
                  class="w-full min-h-[44px] bg-[#f8fafc] border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-semibold text-slate-900 outline-none focus:border-indigo-500"
                >
                  <option :value="null" disabled>-- Pilih Kelas --</option>
                  <option v-for="cls in mySimpleClasses" :key="cls.id_kelas" :value="cls.id_kelas">
                    {{ cls.nama_kelas }} (Shift {{ cls.shift }})
                  </option>
                </select>
              </div>

              <div>
                <label class="block text-sm font-bold text-slate-700 mb-2">
                  2. Pilih Mata Pelajaran
                </label>
                <select
                  v-model="selectedSimpleAllocId"
                  :disabled="!selectedSimpleKelasId"
                  class="w-full min-h-[44px] bg-[#f8fafc] border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-semibold text-slate-900 outline-none focus:border-indigo-500 disabled:opacity-50"
                >
                  <option :value="null" disabled>-- Pilih Mata Pelajaran --</option>
                  <option v-for="al in subjectsForSelectedKelas" :key="al.id_class_subject" :value="al.id_class_subject">
                    {{ al.nama_mapel }} ({{ al.durasi_jp }} JP){{ al.today_status === 'AKTIF' ? ' — Sedang Aktif' : al.today_status === 'SELESAI' ? ' — Selesai Hari Ini' : '' }}
                  </option>
                </select>
              </div>
            </div>

            <!-- Bar Aksi -->
            <div v-if="selectedAllocation" class="pt-4 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <div class="text-sm text-slate-700">
                Terpilih: <strong class="text-slate-900">{{ selectedAllocation.nama_kelas }}</strong> •
                <strong class="text-indigo-600">{{ selectedAllocation.nama_mapel }}</strong>
                <span class="ml-1.5 px-2 py-0.5 rounded bg-indigo-500/15 text-indigo-600 font-mono font-bold text-xs tabular-nums">
                  {{ selectedAllocation.durasi_jp }} JP
                </span>
              </div>

              <div class="w-full sm:w-auto">
                <div
                  v-if="selectedAllocation.is_inval_other"
                  class="min-h-[44px] px-4 py-2.5 rounded-xl bg-amber-500/10 border border-amber-500/30 text-amber-700 text-sm font-semibold text-center flex items-center justify-center"
                >
                  Hari ini diisi oleh {{ selectedAllocation.inval_guru_nama }}
                </div>
                <a
                  v-else-if="selectedAllocation.today_status === 'AKTIF'"
                  :href="`/guru/sesi-kbm/${selectedAllocation.today_session_id}`"
                  class="w-full sm:w-auto min-h-[44px] inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl text-sm font-semibold border border-emerald-600/30 bg-emerald-500/10 hover:bg-emerald-500/20 text-emerald-700 transition-colors"
                >
                  <NavIcon name="bolt" :size="16" />
                  <span>Lanjutkan Absensi &amp; Jurnal</span>
                </a>
                <a
                  v-else-if="selectedAllocation.today_status === 'SELESAI'"
                  :href="`/guru/sesi-kbm/${selectedAllocation.today_session_id}`"
                  class="w-full sm:w-auto min-h-[44px] inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl text-sm font-semibold text-slate-800 bg-slate-100 hover:bg-slate-200 border border-slate-300 transition-colors"
                >
                  <NavIcon name="check" :size="16" />
                  <span>Selesai Hari Ini • Lihat Jurnal</span>
                </a>
                <button
                  v-else
                  type="button"
                  @click="bukaKelasSimple(selectedAllocation)"
                  :disabled="openingClassId === selectedAllocation.id_class_subject"
                  class="w-full sm:w-auto min-h-[44px] inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold border border-indigo-500/40 bg-indigo-500/10 hover:bg-indigo-500/20 text-indigo-600 transition-colors disabled:opacity-50 cursor-pointer tabular-nums"
                >
                  <span>{{ openingClassId === selectedAllocation.id_class_subject ? 'Membuka Kelas...' : `Masuk & Buka Kelas (${selectedAllocation.durasi_jp} JP)` }}</span>
                </button>
              </div>
            </div>
          </div>

          <!-- Kelas yang Sudah Dibuka Hari Ini -->
          <div v-if="todayOpenedAllocations.length > 0" class="space-y-2.5">
            <div class="text-sm font-bold text-slate-700 tabular-nums">
              Kelas yang Sudah Dibuka Hari Ini ({{ todayOpenedAllocations.length }})
            </div>
            <div
              v-for="item in todayOpenedAllocations"
              :key="'today-' + item.id_class_subject"
              class="rounded-2xl border p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
              :class="item.today_status === 'AKTIF' ? 'border-emerald-500/40 bg-emerald-500/5' : 'border-slate-200'"
              style="background: var(--card)"
            >
              <div>
                <div class="flex flex-wrap items-center gap-2">
                  <span class="font-bold text-sm text-slate-900">{{ item.nama_kelas }} — {{ item.nama_mapel }}</span>
                  <span
                    class="text-xs px-2.5 py-0.5 rounded-full font-semibold"
                    :class="item.today_status === 'AKTIF' ? 'bg-emerald-500/15 text-emerald-700' : 'bg-slate-100 text-slate-700 border border-slate-200'"
                  >
                    {{ item.today_status === 'AKTIF' ? 'Sedang Aktif' : 'Selesai' }}
                  </span>
                </div>
                <div class="text-sm text-slate-600 mt-0.5 tabular-nums">{{ item.durasi_jp }} JP • Shift {{ item.shift }}</div>
              </div>
              <a
                v-if="item.today_session_id && !item.is_inval_other"
                :href="`/guru/sesi-kbm/${item.today_session_id}`"
                class="min-h-[44px] px-4 py-2 rounded-xl text-sm font-semibold inline-flex items-center justify-center border border-slate-300 bg-slate-100 hover:bg-slate-200 text-slate-800 transition-colors shrink-0"
              >
                {{ item.today_status === 'AKTIF' ? 'Lanjutkan Kelas' : 'Lihat Jurnal' }}
              </a>
            </div>
          </div>

          <!-- Toggle Lihat Semua Alokasi -->
          <div v-if="simpleAllocations && simpleAllocations.length > 0" class="pt-1">
            <button
              type="button"
              @click="showAllSimpleCards = !showAllSimpleCards"
              class="min-h-[44px] px-4 py-2 rounded-xl border border-slate-200 bg-[#ffffff] hover:bg-slate-100 text-sm font-semibold text-slate-700 inline-flex items-center gap-2 transition-colors cursor-pointer"
            >
              <NavIcon :name="showAllSimpleCards ? 'chevron-left' : 'chevron-right'" :size="15" class="transition-transform" :class="showAllSimpleCards ? '-rotate-90' : 'rotate-90'" />
              <span>{{ showAllSimpleCards ? 'Sembunyikan daftar seluruh kelas saya' : `Lihat seluruh daftar kelas & mapel (${simpleAllocations.length})` }}</span>
            </button>
          </div>

          <template v-if="showAllSimpleCards">
            <div
              v-for="item in (simpleAllocations || [])"
              :key="item.id_class_subject"
              class="rounded-2xl border p-4 sm:p-5 transition-all"
              :class="item.today_status === 'AKTIF' ? 'border-emerald-500/40' : 'border-slate-200'"
              style="background: var(--card)"
            >
              <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                  <div class="flex flex-wrap items-center gap-2 mb-1">
                    <h3 class="font-bold text-base text-slate-900">{{ item.nama_mapel }}</h3>
                    <span class="px-2 py-0.5 rounded bg-indigo-500/15 text-indigo-600 text-xs font-bold tabular-nums">
                      {{ item.durasi_jp }} JP / Sesi
                    </span>
                    <span
                      v-if="item.today_status === 'AKTIF' && !item.is_inval_other"
                      class="px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-700 text-xs font-bold"
                    >
                      Sedang Aktif
                    </span>
                    <span
                      v-else-if="item.today_status === 'SELESAI' && !item.is_inval_other"
                      class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 border border-slate-200 text-xs font-bold"
                    >
                      Selesai Hari Ini
                    </span>
                  </div>
                  <div class="text-sm text-slate-600">
                    Kelas {{ item.nama_kelas }} • Shift {{ item.shift }}
                  </div>
                </div>

                <div class="w-full sm:w-auto flex-shrink-0">
                  <div
                    v-if="item.is_inval_other"
                    class="min-h-[44px] px-4 py-2 rounded-xl bg-amber-500/10 border border-amber-500/20 text-amber-700 text-sm font-semibold text-center flex items-center justify-center"
                  >
                    Diisi oleh {{ item.inval_guru_nama }}
                  </div>
                  <a
                    v-else-if="item.today_status === 'AKTIF'"
                    :href="`/guru/sesi-kbm/${item.today_session_id}`"
                    class="w-full sm:w-auto min-h-[44px] inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold border border-emerald-600/30 bg-emerald-500/10 hover:bg-emerald-500/20 text-emerald-700 transition-colors"
                  >
                    Lanjutkan Kelas
                  </a>
                  <a
                    v-else-if="item.today_status === 'SELESAI'"
                    :href="`/guru/sesi-kbm/${item.today_session_id}`"
                    class="w-full sm:w-auto min-h-[44px] inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-300 transition-colors"
                  >
                    Lihat Jurnal
                  </a>
                  <button
                    v-else
                    type="button"
                    @click="bukaKelasSimple(item)"
                    :disabled="openingClassId === item.id_class_subject"
                    class="w-full sm:w-auto min-h-[44px] inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold border border-slate-300 bg-slate-100 hover:bg-slate-200 text-slate-800 transition-colors disabled:opacity-50 cursor-pointer tabular-nums"
                  >
                    {{ openingClassId === item.id_class_subject ? 'Membuka...' : `Buka Kelas (${item.durasi_jp} JP)` }}
                  </button>
                </div>
              </div>
            </div>
          </template>

          <!-- Empty State Ramah Mode Sederhana -->
          <div
            v-if="!simpleAllocations || simpleAllocations.length === 0"
            class="rounded-2xl border border-slate-200 p-8 sm:p-10 text-center space-y-3"
            style="background: var(--card)"
          >
            <div class="w-12 h-12 rounded-2xl bg-slate-100 border border-slate-200 text-slate-500 mx-auto flex items-center justify-center">
              <NavIcon name="books" :size="24" />
            </div>
            <h3 class="text-base font-bold text-slate-900">Belum ada kelas dan mata pelajaran yang ditugaskan</h3>
            <p class="text-sm text-slate-600 max-w-md mx-auto leading-relaxed">
              Daftar kelas Anda masih kosong. Hubungi Admin Kurikulum untuk menautkan kelas dan mata pelajaran yang Anda ampu. Sambil menunggu, Anda tetap dapat menyiapkan materi ajar.
            </p>
            <div class="pt-2 flex flex-wrap justify-center gap-2.5">
              <a
                href="/guru/perangkat-pembelajaran"
                class="min-h-[44px] px-4 py-2 rounded-xl border border-slate-300 bg-slate-100 hover:bg-slate-200 text-slate-800 text-sm font-semibold inline-flex items-center gap-2 transition-colors"
              >
                <NavIcon name="compass" :size="16" />
                <span>Buka Materi &amp; Tugas</span>
              </a>
              <a
                href="/guru/riwayat-jurnal"
                class="min-h-[44px] px-4 py-2 rounded-xl border border-slate-200 hover:bg-slate-100 text-slate-700 text-sm font-semibold inline-flex items-center gap-2 transition-colors"
              >
                <NavIcon name="history" :size="16" />
                <span>Lihat Riwayat Mengajar</span>
              </a>
            </div>
          </div>
        </div>

        <!-- Kolom Utama Mode Pro: Jadwal Hari Ini (2/3) -->
        <div v-else class="col-span-1 lg:col-span-2 space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <h2 class="text-base font-bold text-slate-900">Jadwal Hari Ini</h2>
              <p class="text-sm text-slate-600">{{ todayLabel }}</p>
            </div>
            <div class="flex items-center gap-2">
              <a
                v-if="isPiketToday"
                href="/guru/tugas-piket"
                class="min-h-[44px] flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold border border-slate-300 bg-slate-100 hover:bg-slate-200 text-slate-800 transition-colors"
              >
                <NavIcon name="badge" :size="16" />
                <span>Tugas Piket</span>
              </a>
              <div class="bg-indigo-500/10 border border-indigo-500/20 px-3 py-1.5 rounded-full text-xs font-semibold text-indigo-600 tabular-nums">
                {{ jadwalList.length }} sesi mengajar
              </div>
            </div>
          </div>

          <!-- LAYAR SELFIE CHECK-IN -->
          <div v-if="activePendingSession" class="rounded-2xl border border-indigo-500/40 bg-indigo-500/10 p-6 flex flex-col items-center justify-center text-center space-y-3">
            <div class="w-12 h-12 rounded-2xl bg-indigo-500/15 text-indigo-600 flex items-center justify-center">
              <NavIcon name="camera" :size="24" />
            </div>
            <h3 class="text-base font-bold text-slate-900">Selfie Check-In Diperlukan</h3>
            <p class="text-sm text-slate-600 max-w-md">
              Ambil foto selfie bersama siswa di dalam kelas untuk mengaktifkan sesi KBM ini.
            </p>
            <a
              :href="`/guru/sesi-kbm/${activePendingSession.id}`"
              class="min-h-[44px] inline-flex items-center gap-2 px-5 py-2.5 rounded-xl border border-indigo-500/40 bg-indigo-500/15 hover:bg-indigo-500/25 text-indigo-600 text-sm font-bold transition-colors"
            >
              <NavIcon name="camera" :size="16" />
              <span>Ambil Foto Selfie</span>
            </a>
          </div>

          <!-- Session Cards -->
          <div
            v-for="sesi in jadwalList"
            :key="sesi.id"
            :class="[
              'relative rounded-2xl border p-4 sm:p-5 transition-all duration-200',
              sesi.isTerlewat
                ? 'border-red-500/50 bg-red-500/5'
                : sesi.isActive
                  ? 'border-indigo-500/40 bg-indigo-500/5'
                  : sesi.id === closestUpcomingSessionId
                    ? 'border-amber-500/40 bg-amber-500/5'
                    : sesi.status === 'SELESAI'
                      ? 'border-slate-200 opacity-75'
                      : 'border-slate-200'
            ]"
            style="background: var(--card)"
          >
            <div class="flex flex-col sm:flex-row sm:items-start gap-4">
              <!-- Time block -->
              <div class="flex items-center sm:items-start sm:flex-col gap-3 sm:gap-1 sm:w-20 flex-shrink-0">
                <div class="text-center w-20 sm:w-auto bg-slate-100 sm:bg-transparent p-2 sm:p-0 rounded-lg tabular-nums">
                  <div class="text-base sm:text-lg font-bold text-slate-900 font-mono">{{ sesi.jamMulai }}</div>
                  <div class="text-xs text-slate-600 mt-0.5">JP {{ sesi.jamKe }}</div>
                  <div class="text-xs text-slate-600 font-mono">{{ sesi.jamSelesai }}</div>
                </div>
              </div>

              <div class="hidden sm:block w-px self-stretch bg-slate-200"></div>

              <!-- Session info -->
              <div class="flex-1 min-w-0 space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                  <h3 class="font-bold text-base text-slate-900">{{ sesi.mapel }}</h3>
                  <span :class="statusBadge(sesi.statusGuru)">{{ sesi.statusGuru }}</span>
                  <span
                    v-if="sesi.isTerlewat"
                    class="px-2 py-0.5 rounded-full text-xs font-bold bg-red-500/15 text-red-500"
                  >
                    Terlewat
                  </span>
                  <span
                    v-else-if="sesi.isActive"
                    class="px-2 py-0.5 rounded-full text-xs font-bold bg-indigo-500/15 text-indigo-600"
                  >
                    Slot Aktif
                  </span>
                  <span
                    v-else-if="sesi.id === closestUpcomingSessionId"
                    class="px-2 py-0.5 rounded-full text-xs font-bold bg-amber-500/15 text-amber-700"
                  >
                    Sesi Berikutnya
                  </span>
                </div>

                <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 text-sm text-slate-600">
                  <span
                    class="px-2 py-0.5 rounded text-xs font-bold"
                    :class="(sesi.shift || 'PAGI').toUpperCase() === 'PAGI'
                      ? 'bg-amber-500/10 text-amber-700 border border-amber-500/20'
                      : 'bg-blue-500/10 text-blue-600 border border-blue-500/20'"
                  >
                    Shift {{ (sesi.shift || 'PAGI').toUpperCase() }}
                  </span>
                  <span class="font-semibold text-slate-800">Kelas {{ sesi.kelas }}</span>
                  <span>Ruang {{ sesi.ruang }}</span>
                  <span class="tabular-nums">{{ sesi.durasiJP }} JP ({{ sesi.durasiMenit }} menit)</span>
                </div>

                <div v-if="sesi.isTerlewat" class="flex items-start gap-2 px-3 py-2 rounded-xl bg-red-500/10 border border-red-500/20">
                  <NavIcon name="alert" :size="16" class="text-red-500 shrink-0 mt-0.5" />
                  <span class="text-sm font-medium text-red-500 leading-snug">Check-in terlewat. Batas maksimal check-in adalah 20 menit setelah sesi dimulai.</span>
                </div>

                <div
                  v-else-if="sesi.status === 'AKTIF' || sesi.status === 'PENDING_AKTIF'"
                  class="flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-3 pt-1"
                >
                  <div class="text-sm text-slate-600 tabular-nums">
                    Siswa hadir: <span class="font-bold text-slate-900">{{ sesi.siswaHadir }}/{{ sesi.siswaTotal }}</span>
                  </div>
                  <div class="flex-1 h-2 rounded-full bg-slate-100">
                    <div
                      class="h-2 rounded-full bg-emerald-500 transition-all"
                      :style="`width:${sesi.siswaTotal > 0 ? (sesi.siswaHadir / sesi.siswaTotal) * 100 : 0}%`"
                    ></div>
                  </div>
                </div>
              </div>

              <!-- Action button block -->
              <div class="w-full sm:w-auto flex-shrink-0 pt-2 sm:pt-0 border-t border-slate-200 sm:border-0">
                <div
                  v-if="sesi.isTerlewat"
                  class="w-full sm:w-auto min-h-[44px] flex items-center justify-center px-4 py-2 rounded-xl text-sm font-semibold text-red-500 bg-red-500/10 border border-red-500/20"
                >
                  Terlewat
                </div>
                <button
                  v-else-if="sesi.isActive && sesi.status === 'PENDING'"
                  type="button"
                  @click="mulaiSesi(sesi)"
                  class="w-full sm:w-auto min-h-[44px] flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold text-white bg-indigo-600 hover:bg-indigo-500 transition-colors cursor-pointer"
                >
                  <span>Mulai Sesi KBM</span>
                </button>
                <a
                  v-else-if="sesi.status === 'SCANNING'"
                  :href="`/guru/sesi-kbm/${sesi.id}`"
                  class="w-full sm:w-auto min-h-[44px] flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl text-sm font-semibold border border-slate-300 bg-slate-100 hover:bg-slate-200 text-slate-800 transition-colors"
                >
                  <NavIcon name="camera" :size="16" />
                  <span>Selfie Check-in</span>
                </a>
                <a
                  v-else-if="sesi.status === 'AKTIF' || sesi.status === 'PENDING_AKTIF'"
                  :href="`/guru/sesi-kbm/${sesi.id}`"
                  class="w-full sm:w-auto min-h-[44px] flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl text-sm font-semibold border border-emerald-600/30 bg-emerald-500/10 hover:bg-emerald-500/20 text-emerald-700 transition-colors"
                >
                  <NavIcon name="clipboard" :size="16" />
                  <span>Lihat Absensi</span>
                </a>
                <div
                  v-else-if="sesi.statusSesi === 'SELESAI'"
                  class="w-full sm:w-auto min-h-[44px] flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl text-sm font-semibold text-slate-600 bg-slate-100 border border-slate-200"
                >
                  <NavIcon name="check" :size="15" />
                  <span>Selesai</span>
                </div>
                <div
                  v-else
                  class="w-full sm:w-auto min-h-[44px] flex items-center justify-center px-4 py-2 rounded-xl text-sm font-semibold text-slate-600 bg-slate-100 border border-slate-200 tabular-nums"
                >
                  <span v-if="sesi.id === closestUpcomingSessionId" class="text-amber-700 font-bold">
                    {{ getCountdownText(sesi) }}
                  </span>
                  <span v-else>
                    Menunggu Jam
                  </span>
                </div>
              </div>
            </div>
          </div>

          <!-- Empty State Ramah Mode Pro -->
          <div
            v-if="jadwalList.length === 0"
            class="rounded-2xl border border-slate-200 p-8 sm:p-10 text-center space-y-3"
            style="background: var(--card)"
          >
            <div class="w-12 h-12 rounded-2xl bg-slate-100 border border-slate-200 text-slate-500 mx-auto flex items-center justify-center">
              <NavIcon name="calendar" :size="24" />
            </div>
            <h3 class="text-base font-bold text-slate-900">Belum ada jadwal mengajar hari ini</h3>
            <p class="text-sm text-slate-600 max-w-md mx-auto leading-relaxed">
              Anda tidak memiliki slot jam pelajaran yang dijadwalkan hari ini. Gunakan waktu ini untuk memeriksa tugas siswa atau melengkapi perangkat ajar.
            </p>
            <div class="pt-2 flex flex-wrap justify-center gap-2.5">
              <a
                href="/guru/perangkat-pembelajaran"
                class="min-h-[44px] px-4 py-2 rounded-xl border border-slate-300 bg-slate-100 hover:bg-slate-200 text-slate-800 text-sm font-semibold inline-flex items-center gap-2 transition-colors"
              >
                <NavIcon name="compass" :size="16" />
                <span>Kelola Materi &amp; Tugas</span>
              </a>
              <a
                href="/guru/jadwal"
                class="min-h-[44px] px-4 py-2 rounded-xl border border-slate-200 hover:bg-slate-100 text-slate-700 text-sm font-semibold inline-flex items-center gap-2 transition-colors"
              >
                <NavIcon name="calendar" :size="16" />
                <span>Lihat Jadwal Mingguan</span>
              </a>
            </div>
          </div>
        </div>

        <!-- 4. KOLOM SEKUNDER (DILIPAT SECARA DEFAULT AGAR TIDAK PADAT) (1/3) -->
        <div class="space-y-3">

          <!-- Panel Collapsible 1: Jam Mengajar Bulan Ini -->
          <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
            <button
              type="button"
              @click="showStatsPanel = !showStatsPanel"
              class="w-full min-h-[52px] px-5 py-3.5 flex items-center justify-between gap-3 text-left hover:bg-slate-100/60 transition-colors cursor-pointer"
            >
              <div>
                <div class="text-sm font-bold text-slate-900">Jam Mengajar Bulan Ini</div>
                <div class="text-xs text-slate-600 tabular-nums">
                  {{ simpleStats?.pertemuan_bulan_ini ?? 0 }} pertemuan • {{ simpleStats?.jp_bulan_ini ?? 0 }} JP tercatat
                </div>
              </div>
              <NavIcon
                name="chevron-right"
                :size="16"
                class="text-slate-500 transition-transform shrink-0"
                :class="{ 'rotate-90': showStatsPanel }"
              />
            </button>

            <div v-if="showStatsPanel" class="px-5 pb-5 pt-2 border-t border-slate-200 space-y-3">
              <div class="grid grid-cols-3 gap-2.5 tabular-nums">
                <div class="text-center p-2.5 rounded-xl bg-slate-100">
                  <div class="text-xl font-extrabold text-emerald-700">{{ simpleStats?.pertemuan_bulan_ini ?? 0 }}</div>
                  <div class="text-xs text-slate-600 mt-0.5">Pertemuan</div>
                </div>
                <div class="text-center p-2.5 rounded-xl bg-slate-100">
                  <div class="text-xl font-extrabold text-indigo-600">{{ simpleStats?.jp_bulan_ini ?? 0 }}</div>
                  <div class="text-xs text-slate-600 mt-0.5">Total JP</div>
                </div>
                <div class="text-center p-2.5 rounded-xl bg-slate-100">
                  <div class="text-xl font-extrabold text-amber-700">{{ simpleStats?.target_jp_mingguan ?? 0 }}</div>
                  <div class="text-xs text-slate-600 mt-0.5">Target/Mgg</div>
                </div>
              </div>
              <p class="text-xs text-slate-600 leading-relaxed">
                Dihitung otomatis dari sesi kelas yang Anda buka dan jalankan pada bulan berjalan.
              </p>
            </div>
          </div>

          <!-- Panel Collapsible 2: Mapel Diampu -->
          <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
            <button
              type="button"
              @click="showMapelPanel = !showMapelPanel"
              class="w-full min-h-[52px] px-5 py-3.5 flex items-center justify-between gap-3 text-left hover:bg-slate-100/60 transition-colors cursor-pointer"
            >
              <div>
                <div class="text-sm font-bold text-slate-900">Mapel Diampu</div>
                <div class="text-xs text-slate-600 tabular-nums">
                  {{ mapelDiampuList.length }} mata pelajaran aktif
                </div>
              </div>
              <NavIcon
                name="chevron-right"
                :size="16"
                class="text-slate-500 transition-transform shrink-0"
                :class="{ 'rotate-90': showMapelPanel }"
              />
            </button>

            <div v-if="showMapelPanel" class="px-5 pb-5 pt-2 border-t border-slate-200">
              <div v-if="mapelDiampuList.length === 0" class="py-3 text-sm text-slate-600 leading-relaxed">
                Belum ada mata pelajaran yang dipetakan untuk akun Anda. Hubungi Admin Kurikulum untuk penambahan.
              </div>
              <div v-else class="divide-y divide-slate-200">
                <div
                  v-for="mapel in mapelDiampuList"
                  :key="mapel.nama + '-' + mapel.kelas"
                  class="flex items-center justify-between gap-3 py-2.5"
                >
                  <div class="min-w-0">
                    <div class="text-sm font-semibold text-slate-900 truncate">{{ mapel.nama }}</div>
                    <div class="text-xs text-slate-600 truncate">{{ mapel.kelas }}</div>
                  </div>
                  <div class="text-xs font-bold text-indigo-600 shrink-0 tabular-nums">{{ mapel.jp }} JP/mgg</div>
                </div>
              </div>
            </div>
          </div>

          <!-- Panel Collapsible 3: Menu Cepat -->
          <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
            <button
              type="button"
              @click="showQuickLinksPanel = !showQuickLinksPanel"
              class="w-full min-h-[52px] px-5 py-3.5 flex items-center justify-between gap-3 text-left hover:bg-slate-100/60 transition-colors cursor-pointer"
            >
              <div>
                <div class="text-sm font-bold text-slate-900">Menu Cepat</div>
                <div class="text-xs text-slate-600">Pintasan materi, penilaian, dan soal</div>
              </div>
              <NavIcon
                name="chevron-right"
                :size="16"
                class="text-slate-500 transition-transform shrink-0"
                :class="{ 'rotate-90': showQuickLinksPanel }"
              />
            </button>

            <div v-if="showQuickLinksPanel" class="px-3 pb-3 pt-2 border-t border-slate-200 space-y-1">
              <a
                v-for="link in quickLinks"
                :key="link.href"
                :href="link.href"
                class="min-h-[44px] flex items-center gap-3 px-3 py-2 rounded-xl hover:bg-slate-100 transition-colors text-slate-700 hover:text-slate-900"
              >
                <NavIcon :name="link.icon" :size="16" class="text-slate-500" />
                <span class="text-sm font-medium">{{ link.label }}</span>
                <NavIcon name="chevron-right" :size="14" class="ml-auto text-slate-400" />
              </a>
            </div>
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
import NavIcon from '@/Components/NavIcon.vue';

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
  missingTpMaterialsSummary: Array,
  missingProductiveCpClaims: { type: Array, default: () => [] },
  simpleStats: Object,
});

const page = usePage();
const isSimpleMode = computed(() => (props.operationMode || page.props.app?.settings?.operation_mode) === 'SIMPLE');
const openingClassId = ref(null);
const showAllSimpleCards = ref(false);
const masukKelasCardRef = ref(null);

// Panel sekunder dilipat secara default untuk menjaga dashboard tidak padat
const showStatsPanel = ref(false);
const showMapelPanel = ref(false);
const showQuickLinksPanel = ref(false);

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

const primaryActiveSession = computed(() => {
  return (props.activeSessionsToday && props.activeSessionsToday.length > 0)
    ? props.activeSessionsToday[0]
    : null;
});

const totalUrgentCount = computed(() => {
  return (props.isPiketToday ? 1 : 0)
    + (props.invalSessionsToday?.length || 0)
    + (props.ungradedTasks?.length || 0)
    + (props.missingProductiveCpClaims?.length || 0)
    + (props.missingTpMaterialsSummary?.length || 0);
});

const hasUrgentItems = computed(() => totalUrgentCount.value > 0);

const bukaKelasSimple = (item) => {
  openingClassId.value = item.id_class_subject;
  router.post('/guru/sesi-kbm/buka-kelas', {
    id_class_subject: item.id_class_subject,
  }, {
    onFinish: () => { openingClassId.value = null; },
  });
};

const handleHeroPrimaryAction = () => {
  if (
    selectedAllocation.value
    && !selectedAllocation.value.is_inval_other
    && !selectedAllocation.value.today_status
    && (props.simpleAllocations || []).length === 1
  ) {
    bukaKelasSimple(selectedAllocation.value);
    return;
  }

  if (masukKelasCardRef.value) {
    masukKelasCardRef.value.scrollIntoView({ behavior: 'smooth', block: 'center' });
    masukKelasCardRef.value.focus();
  }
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

// Data jadwal dari database (Mode Pro)
const jadwalList = computed(() => {
  if (!props.jadwal) return [];
  const mapped = props.jadwal.map((j) => ({
    ...j,
    isActive: j.is_active,
    isTerlewat: j.is_terlewat ?? false,
    status: j.status_sesi,
    statusSesi: j.status_sesi,
    jamMulai: j.jamMulai,
    jamSelesai: j.jamSelesai,
    durasiJP: j.durasiJP ?? 1,
    durasiMenit: j.durasiMenit ?? 45,
    siswaHadir: j.siswaHadir ?? 0,
    siswaTotal: j.siswaTotal ?? 36,
  }));

  return mapped.sort((a, b) => {
    const aHighlighted = a.isActive || (closestUpcomingSessionId.value && a.id === closestUpcomingSessionId.value);
    const bHighlighted = b.isActive || (closestUpcomingSessionId.value && b.id === closestUpcomingSessionId.value);

    if (aHighlighted && !bHighlighted) return -1;
    if (!aHighlighted && bHighlighted) return 1;

    const aShift = (a.shift || 'PAGI').toUpperCase();
    const bShift = (b.shift || 'PAGI').toUpperCase();

    if (aShift !== bShift) {
      return aShift === 'PAGI' ? -1 : 1;
    }

    return a.jam_ke - b.jam_ke;
  });
});

const activePendingSession = computed(() => {
  return props.jadwal?.find((j) => j.status_sesi === 'SCANNING' && j.is_active);
});

const nextActionableProSession = computed(() => {
  return jadwalList.value.find((j) => j.isActive || j.status === 'AKTIF' || j.status === 'PENDING_AKTIF') || null;
});

const mapelDiampuList = computed(() => {
  return Array.isArray(props.mapelDiampu) ? props.mapelDiampu : [];
});

const quickLinks = [
  { href: '/guru/perangkat-pembelajaran', icon: 'compass', label: 'Materi & Tugas' },
  { href: '/guru/nilai-akhir', icon: 'clipboard', label: 'Nilai & Rapor' },
  { href: '/guru/bank-soal', icon: 'doc', label: 'Bank Soal & Ujian Live' },
  { href: '/guru/riwayat-jurnal', icon: 'history', label: 'Riwayat Mengajar' },
];

const statusBadge = (s) => ({
  'HADIR': 'badge-hadir',
  'AKTIF': 'badge-aktif',
  'TERLAMBAT': 'badge-terlambat',
  'PENDING': 'badge-pending',
  'ALPA': 'badge-alpa',
}[s] || 'badge-pending');

const mulaiSesi = (sesi) => {
  router.post(`/guru/sesi-kbm/${sesi.id}/mulai`, {}, {
    onSuccess: () => router.visit(`/guru/sesi-kbm/${sesi.id}`),
  });
};
</script>
