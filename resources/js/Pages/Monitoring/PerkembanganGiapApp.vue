<template>
  <Head :title="pageTitle" />

  <AppLayout
    :title="pageTitle"
    :subtitle="pageSubtitle"
  >
    <div class="space-y-6 max-w-7xl">
      <!-- Empty state jika guru bukan wali kelas -->
      <div v-if="mode === 'walikelas' && !kelas" class="rounded-2xl border border-amber-500/30 bg-amber-500/10 p-6 text-center">
        <div class="text-lg font-bold text-amber-700">Anda Belum Ditugaskan Sebagai Wali Kelas</div>
        <p class="text-sm text-slate-600 mt-1">Hubungi Admin Kurikulum untuk menautkan kelas perwalian Anda.</p>
      </div>

      <template v-else>
        <!-- HERO OVERVIEW & PARTISIPASI BESAR -->
        <section class="rounded-2xl border border-slate-200 p-5 sm:p-6 space-y-5" style="background: var(--card)">
          <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="space-y-1">
              <div class="inline-flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-indigo-600">
                <NavIcon name="target" :size="15" />
                <span>{{ mode === 'admin' ? 'Dashboard Progres Sekolah' : `Monitoring Kelas ${kelas?.nama_kelas || ''}` }}</span>
              </div>
              <h2 class="text-xl sm:text-2xl font-extrabold text-slate-900">
                Partisipasi &amp; Capaian GiapApp Siswa
              </h2>
              <p class="text-sm text-slate-600">
                Pantau sebaran level 5 kategori, keaktifan per shift dan kelas, tren latihan 14 hari terakhir, serta catatan anti-curang.
              </p>
            </div>

            <div class="w-full lg:w-72 p-4 rounded-2xl border border-slate-200 bg-slate-100 space-y-2 tabular-nums">
              <div class="flex items-center justify-between text-sm">
                <span class="font-semibold text-slate-700">Tingkat Partisipasi</span>
                <span class="font-extrabold text-indigo-600">{{ participationPct }}%</span>
              </div>
              <div class="w-full h-2.5 rounded-full bg-slate-200 overflow-hidden">
                <div class="h-full rounded-full bg-indigo-600 transition-all duration-300" :style="{ width: participationPct + '%' }"></div>
              </div>
              <div class="text-xs text-slate-600">
                {{ summary.siswa_aktif_giap || 0 }} dari {{ summary.total_siswa || 0 }} siswa sudah berlatih
              </div>
            </div>
          </div>

          <!-- 5 KPI Utama -->
          <div class="grid grid-cols-2 lg:grid-cols-5 gap-3 sm:gap-4">
            <div class="rounded-2xl border border-slate-200 bg-slate-100 p-4">
              <div class="text-xs font-bold uppercase tracking-wider text-slate-500">Siswa Terpantau</div>
              <div class="text-2xl sm:text-3xl font-extrabold text-slate-900 mt-1 tabular-nums">{{ summary.total_siswa || 0 }}</div>
              <div class="text-xs text-slate-600 mt-1 tabular-nums">{{ summary.siswa_aktif_giap || 0 }} aktif berlatih</div>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-slate-100 p-4">
              <div class="text-xs font-bold uppercase tracking-wider text-slate-500">Total Sesi</div>
              <div class="text-2xl sm:text-3xl font-extrabold text-indigo-600 mt-1 tabular-nums">{{ summary.total_sesi || 0 }}</div>
              <div class="text-xs text-slate-600 mt-1 tabular-nums">{{ summary.total_lulus || 0 }} sesi lulus</div>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-slate-100 p-4">
              <div class="text-xs font-bold uppercase tracking-wider text-slate-500">Tingkat Kelulusan</div>
              <div class="text-2xl sm:text-3xl font-extrabold text-emerald-700 mt-1 tabular-nums">{{ passRatePct }}%</div>
              <div class="text-xs text-slate-600 mt-1">Naik level otomatis</div>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-slate-100 p-4">
              <div class="text-xs font-bold uppercase tracking-wider text-slate-500">Rata-Rata Skor</div>
              <div class="text-2xl sm:text-3xl font-extrabold text-slate-900 mt-1 tabular-nums">{{ summary.rata_skor ?? 0 }}</div>
              <div class="text-xs text-slate-600 mt-1">Skala 0 – 100</div>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-slate-100 p-4 col-span-2 lg:col-span-1">
              <div class="text-xs font-bold uppercase tracking-wider text-slate-500">Pelanggaran Fokus</div>
              <div class="text-2xl sm:text-3xl font-extrabold mt-1 tabular-nums" :class="(summary.total_pelanggaran || 0) > 0 ? 'text-amber-700' : 'text-emerald-700'">
                {{ summary.total_pelanggaran || 0 }}x
              </div>
              <div class="text-xs text-slate-600 mt-1">Catatan anti-curang</div>
            </div>
          </div>
        </section>

        <!-- FILTER & EXPORT BAR -->
        <section class="rounded-2xl border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-3" style="background: var(--card)">
          <div class="flex flex-wrap items-center gap-2.5">
            <select v-if="mode === 'admin'" v-model="filterForm.shift" @change="applyFilters" class="min-h-[44px] bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2 text-sm text-slate-900 outline-none">
              <option value="">Semua Shift</option>
              <option value="PAGI">Shift Pagi</option>
              <option value="SIANG">Shift Siang</option>
            </select>

            <select v-if="mode === 'admin'" v-model="filterForm.id_kelas" @change="applyFilters" class="min-h-[44px] bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2 text-sm text-slate-900 outline-none">
              <option value="">Semua Kelas</option>
              <option v-for="cls in classes" :key="cls.id_kelas" :value="String(cls.id_kelas)">
                {{ cls.nama_kelas }} ({{ cls.shift_operasional || 'PAGI' }})
              </option>
            </select>

            <input
              v-model="filterForm.search"
              @keyup.enter="applyFilters"
              type="text"
              placeholder="Cari nama atau NIS siswa..."
              class="min-h-[44px] bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2 text-sm text-slate-900 outline-none w-60"
            />
            <button @click="applyFilters" class="min-h-[44px] px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-semibold cursor-pointer">
              Filter
            </button>
            <button
              v-if="hasActiveFilters"
              type="button"
              @click="resetFilters"
              class="min-h-[44px] px-3.5 py-2 rounded-xl border border-slate-300 bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm font-semibold cursor-pointer"
            >
              Reset
            </button>
          </div>

          <a :href="exportUrl" class="min-h-[44px] px-4 py-2 rounded-xl border border-slate-300 bg-slate-100 hover:bg-slate-200 text-slate-800 text-sm font-semibold inline-flex items-center gap-2 transition-colors">
            <NavIcon name="download" :size="16" /> Export Rekap CSV
          </a>
        </section>

        <!-- PROGRES 5 KATEGORI AKM & LOGIKA -->
        <section v-if="categoryBreakdown && categoryBreakdown.length > 0" class="space-y-3">
          <div class="flex items-center justify-between">
            <h3 class="text-base font-bold text-slate-900">Capaian per Kategori Latihan (5 Pilar)</h3>
            <span class="text-xs text-slate-600">Distribusi level saat ini di setiap kategori</span>
          </div>
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3.5">
            <div
              v-for="cat in categoryBreakdown"
              :key="cat.slug"
              class="rounded-2xl border border-slate-200 p-4 space-y-3"
              style="background: var(--card)"
            >
              <div class="flex items-start justify-between gap-2">
                <div class="text-sm font-bold text-slate-900 leading-snug">{{ cat.nama }}</div>
                <span class="px-2 py-0.5 rounded-full bg-indigo-500/15 text-indigo-600 text-xs font-bold shrink-0 tabular-nums">
                  Avg L{{ cat.avg_level }}
                </span>
              </div>

              <div class="space-y-1.5 tabular-nums">
                <div class="flex items-center justify-between text-xs text-slate-600">
                  <span>Kelulusan Sesi</span>
                  <span class="font-bold text-slate-900">{{ cat.pass_rate }}% ({{ cat.total_lulus }}/{{ cat.total_sesi }})</span>
                </div>
                <div class="w-full h-2 rounded-full bg-slate-200 overflow-hidden">
                  <div class="h-full rounded-full bg-emerald-600" :style="{ width: cat.pass_rate + '%' }"></div>
                </div>
              </div>

              <div class="grid grid-cols-2 gap-2 text-xs tabular-nums pt-1 border-t border-slate-200">
                <div>
                  <span class="text-slate-500 block">Rata Skor</span>
                  <span class="font-bold text-sm text-slate-900">{{ cat.rata_skor }}</span>
                </div>
                <div>
                  <span class="text-slate-500 block">Level Tertinggi</span>
                  <span class="font-bold text-sm text-indigo-600">Level {{ cat.max_level }}</span>
                </div>
              </div>

              <div class="grid grid-cols-4 gap-1 text-center text-[11px] tabular-nums pt-1">
                <div class="rounded-lg bg-slate-100 py-1">
                  <div class="font-bold text-slate-800">{{ cat.distribution?.L1 ?? 0 }}</div>
                  <div class="text-slate-500">L1</div>
                </div>
                <div class="rounded-lg bg-slate-100 py-1">
                  <div class="font-bold text-slate-800">{{ cat.distribution?.L2 ?? 0 }}</div>
                  <div class="text-slate-500">L2</div>
                </div>
                <div class="rounded-lg bg-slate-100 py-1">
                  <div class="font-bold text-slate-800">{{ cat.distribution?.L3 ?? 0 }}</div>
                  <div class="text-slate-500">L3</div>
                </div>
                <div class="rounded-lg bg-emerald-500/10 py-1">
                  <div class="font-bold text-emerald-700">{{ cat.distribution?.L4_plus ?? 0 }}</div>
                  <div class="text-emerald-700">L4+</div>
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- ANALITIK ADMIN: TREN 14 HARI + PERBANDINGAN SHIFT + REKAP PER KELAS -->
        <section v-if="mode === 'admin'" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
          <!-- Tren Aktivitas 14 Hari -->
          <div class="lg:col-span-2 rounded-2xl border border-slate-200 p-5 space-y-4" style="background: var(--card)">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div>
                <h3 class="text-base font-bold text-slate-900">Tren Aktivitas Latihan (14 Hari Terakhir)</h3>
                <p class="text-xs text-slate-600">Jumlah sesi selesai vs sesi lulus per hari.</p>
              </div>
              <div class="flex items-center gap-3 text-xs text-slate-600">
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-indigo-500/35"></span> Total Sesi</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-emerald-600"></span> Lulus</span>
              </div>
            </div>

            <div class="h-44 flex items-end gap-1.5 sm:gap-2 pt-4 border-b border-slate-200 pb-2">
              <div
                v-for="day in dailyActivity"
                :key="day.tanggal"
                class="flex-1 flex flex-col items-center justify-end h-full group relative"
                :title="`${day.tanggal}: ${day.total_sesi} sesi, ${day.total_lulus} lulus (Rata skor ${day.rata_skor})`"
              >
                <div class="text-[10px] font-bold text-slate-700 mb-1 tabular-nums opacity-80">
                  {{ day.total_sesi > 0 ? day.total_sesi : '' }}
                </div>
                <div class="w-full max-w-[26px] flex flex-col justify-end rounded-t-md bg-indigo-500/25 overflow-hidden relative"
                     :style="{ height: dayBarHeight(day.total_sesi) + '%' }">
                  <div
                    class="w-full bg-emerald-600 transition-all"
                    :style="{ height: day.total_sesi > 0 ? Math.round((day.total_lulus / day.total_sesi) * 100) + '%' : '0%' }"
                  ></div>
                </div>
              </div>
            </div>
            <div class="flex items-center justify-between gap-1 text-[10px] text-slate-500 tabular-nums">
              <span v-for="(day, idx) in dailyActivity" :key="'lbl-' + day.tanggal" class="flex-1 text-center truncate">
                {{ idx % 2 === 0 || idx === dailyActivity.length - 1 ? day.label : '' }}
              </span>
            </div>
          </div>

          <!-- Perbandingan Shift Pagi vs Siang -->
          <div class="rounded-2xl border border-slate-200 p-5 space-y-4" style="background: var(--card)">
            <div>
              <h3 class="text-base font-bold text-slate-900">Perbandingan 2 Shift</h3>
              <p class="text-xs text-slate-600">Partisipasi dan capaian siswa Pagi vs Siang.</p>
            </div>

            <div class="space-y-3">
              <div
                v-for="sh in shiftBreakdown"
                :key="sh.shift"
                class="p-3.5 rounded-xl border border-slate-200 bg-slate-100 space-y-2 tabular-nums"
              >
                <div class="flex items-center justify-between">
                  <span class="text-sm font-bold text-slate-900">Shift {{ sh.shift }}</span>
                  <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-indigo-500/15 text-indigo-600">
                    {{ sh.partisipasi_pct }}% aktif
                  </span>
                </div>
                <div class="w-full h-2 rounded-full bg-slate-200 overflow-hidden">
                  <div class="h-full rounded-full bg-indigo-600" :style="{ width: sh.partisipasi_pct + '%' }"></div>
                </div>
                <div class="grid grid-cols-3 gap-2 text-xs pt-1">
                  <div>
                    <span class="text-slate-500 block">Siswa</span>
                    <span class="font-bold text-slate-900">{{ sh.siswa_aktif }}/{{ sh.total_siswa }}</span>
                  </div>
                  <div>
                    <span class="text-slate-500 block">Sesi / Lulus</span>
                    <span class="font-bold text-emerald-700">{{ sh.total_sesi }} / {{ sh.total_lulus }}</span>
                  </div>
                  <div>
                    <span class="text-slate-500 block">Rata Skor</span>
                    <span class="font-bold text-slate-900">{{ sh.rata_skor }}</span>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- REKAP PROGRES PER KELAS (KHUSUS ADMIN) -->
        <section v-if="mode === 'admin' && classBreakdown && classBreakdown.length > 0" class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
          <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 bg-slate-100">
            <div>
              <h3 class="font-bold text-base text-slate-900">Progres per Kelas ({{ classBreakdown.length }} kelas)</h3>
              <p class="text-xs text-slate-600">Klik tombol "Fokus Kelas" untuk menyaring daftar siswa ke kelas terkait.</p>
            </div>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
              <thead>
                <tr class="bg-slate-100 border-b border-slate-200 text-xs font-bold text-slate-600 uppercase tracking-wider">
                  <th class="px-4 py-3">Kelas</th>
                  <th class="px-3 py-3 text-center">Shift</th>
                  <th class="px-4 py-3">Partisipasi Siswa</th>
                  <th class="px-3 py-3 text-center">Avg Level</th>
                  <th class="px-3 py-3 text-center">Sesi / Lulus</th>
                  <th class="px-3 py-3 text-center">Rata Skor</th>
                  <th class="px-3 py-3 text-center">Anti-Curang</th>
                  <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-200 text-sm">
                <tr v-for="cls in classBreakdown" :key="cls.id_kelas" class="hover:bg-slate-100/70 transition-colors">
                  <td class="px-4 py-3 font-bold text-slate-900">{{ cls.nama_kelas }}</td>
                  <td class="px-3 py-3 text-center">
                    <span class="px-2 py-0.5 rounded-full text-xs font-bold" :class="cls.shift === 'SIANG' ? 'bg-indigo-500/15 text-indigo-600' : 'bg-sky-500/15 text-sky-700'">
                      {{ cls.shift }}
                    </span>
                  </td>
                  <td class="px-4 py-3 tabular-nums min-w-[170px]">
                    <div class="flex items-center justify-between text-xs mb-1">
                      <span class="font-semibold text-slate-800">{{ cls.siswa_aktif }}/{{ cls.total_siswa }} siswa</span>
                      <span class="font-bold text-indigo-600">{{ cls.partisipasi_pct }}%</span>
                    </div>
                    <div class="w-full h-1.5 rounded-full bg-slate-200 overflow-hidden">
                      <div class="h-full rounded-full bg-indigo-600" :style="{ width: cls.partisipasi_pct + '%' }"></div>
                    </div>
                  </td>
                  <td class="px-3 py-3 text-center font-bold text-slate-900 tabular-nums">L{{ cls.avg_level }}</td>
                  <td class="px-3 py-3 text-center tabular-nums">
                    <span class="font-semibold text-slate-900">{{ cls.total_sesi }}</span>
                    <span class="text-slate-500"> / </span>
                    <span class="font-semibold text-emerald-700">{{ cls.total_lulus }} ({{ cls.pass_rate }}%)</span>
                  </td>
                  <td class="px-3 py-3 text-center font-bold text-slate-900 tabular-nums">{{ cls.rata_skor }}</td>
                  <td class="px-3 py-3 text-center tabular-nums">
                    <span v-if="cls.total_pelanggaran === 0" class="px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-500/15 text-emerald-700">Bersih</span>
                    <span v-else class="px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-500/20 text-amber-700">{{ cls.total_pelanggaran }}x</span>
                  </td>
                  <td class="px-4 py-3 text-right">
                    <button
                      type="button"
                      @click="focusClass(cls.id_kelas)"
                      class="min-h-[38px] px-3 py-1.5 rounded-lg border border-slate-300 bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-semibold cursor-pointer"
                    >
                      Fokus Kelas
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- SOROTAN SISWA: TOP KONSISTEN & PERLU PERHATIAN -->
        <section v-if="highlights" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
          <div class="rounded-2xl border border-slate-200 p-5 space-y-3" style="background: var(--card)">
            <div class="flex items-center justify-between">
              <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                <NavIcon name="award" :size="18" class="text-indigo-600" />
                <span>Siswa Paling Aktif &amp; Konsisten</span>
              </h3>
              <span class="text-xs text-slate-500">Top 5 lulus &amp; skor</span>
            </div>
            <div v-if="!highlights.top_students || highlights.top_students.length === 0" class="text-sm text-slate-500 py-4 text-center">
              Belum ada siswa yang menyelesaikan sesi GiapApp.
            </div>
            <div v-else class="divide-y divide-slate-200">
              <div v-for="(st, idx) in highlights.top_students" :key="'top-' + st.id_siswa" class="py-2.5 flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                  <span class="w-7 h-7 rounded-full bg-indigo-500/15 text-indigo-600 text-xs font-bold flex items-center justify-center shrink-0 tabular-nums">{{ idx + 1 }}</span>
                  <div class="min-w-0">
                    <div class="text-sm font-bold text-slate-900 truncate">{{ st.nama }}</div>
                    <div class="text-xs text-slate-600">{{ st.nama_kelas }} • Shift {{ st.shift }}</div>
                  </div>
                </div>
                <div class="text-right shrink-0 tabular-nums">
                  <div class="text-sm font-extrabold text-emerald-700">{{ st.total_lulus }} Lulus</div>
                  <div class="text-xs text-slate-600">Rata {{ st.rata_skor }}</div>
                </div>
              </div>
            </div>
          </div>

          <div class="rounded-2xl border border-slate-200 p-5 space-y-3" style="background: var(--card)">
            <div class="flex items-center justify-between">
              <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                <NavIcon name="alert" :size="18" class="text-amber-600" />
                <span>Perhatian &amp; Kepatuhan Fokus</span>
              </h3>
              <span class="text-xs font-semibold text-slate-600 tabular-nums">{{ highlights.inactive_count || 0 }} siswa belum berlatih</span>
            </div>
            <div v-if="!highlights.flagged_students || highlights.flagged_students.length === 0" class="p-4 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-sm text-emerald-700">
              Tidak ada catatan pelanggaran fokus/anti-curang pada cakupan filter ini.
            </div>
            <div v-else class="divide-y divide-slate-200">
              <div v-for="st in highlights.flagged_students" :key="'flag-' + st.id_siswa" class="py-2.5 flex items-center justify-between gap-3">
                <div class="min-w-0">
                  <div class="text-sm font-bold text-slate-900 truncate">{{ st.nama }}</div>
                  <div class="text-xs text-slate-600">{{ st.nama_kelas }} • {{ st.total_sesi }} sesi</div>
                </div>
                <button
                  type="button"
                  @click="selectedStudent = st"
                  class="px-3 py-1.5 rounded-lg bg-amber-500/15 text-amber-700 text-xs font-bold shrink-0 cursor-pointer tabular-nums"
                >
                  {{ st.total_pelanggaran }}x pelanggaran
                </button>
              </div>
            </div>
          </div>
        </section>

        <!-- TABEL PROGRES 5 KATEGORI PER SISWA -->
        <section class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
          <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 bg-slate-100">
            <h3 class="font-bold text-base text-slate-900">Peta Level 5 Kategori Siswa ({{ students.length }} siswa)</h3>
            <span class="text-xs text-slate-600">Klik "Rincian" untuk melihat riwayat Sprint &amp; AKM siswa</span>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
              <thead>
                <tr class="bg-slate-100 border-b border-slate-200 text-xs font-bold text-slate-600 uppercase tracking-wider">
                  <th class="px-4 py-3">Siswa &amp; Kelas</th>
                  <th v-for="cat in categories" :key="cat.slug" class="px-3 py-3 text-center">{{ cat.nama }}</th>
                  <th class="px-3 py-3 text-center">Sesi / Lulus</th>
                  <th class="px-3 py-3 text-center">Rata Skor</th>
                  <th class="px-3 py-3 text-center">Anti-Curang</th>
                  <th class="px-4 py-3 text-center">Aksi</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="students.length === 0">
                  <td colspan="10" class="px-4 py-8 text-center text-sm text-slate-500">Tidak ada data siswa yang sesuai filter.</td>
                </tr>
                <tr v-for="st in students" :key="st.id_siswa" class="border-b border-slate-200 hover:bg-slate-100/70 transition-colors">
                  <td class="px-4 py-3">
                    <div class="text-sm font-semibold text-slate-900">{{ st.nama }}</div>
                    <div class="text-xs text-slate-600">
                      {{ st.nis }} • {{ st.nama_kelas }}
                      <span class="ml-1 px-1.5 py-0.5 rounded-full text-[11px] font-bold" :class="st.shift === 'SIANG' ? 'bg-indigo-500/15 text-indigo-600' : 'bg-sky-500/15 text-sky-700'">
                        {{ st.shift }}
                      </span>
                    </div>
                  </td>
                  <td v-for="cat in categories" :key="cat.slug" class="px-3 py-3 text-center tabular-nums">
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-bold"
                      :class="(st.levels[cat.slug]?.highest_passed_level || 0) > 0 ? 'bg-emerald-500/15 text-emerald-700' : 'bg-slate-200 text-slate-700'">
                      L{{ st.levels[cat.slug]?.current_level || 1 }}
                    </span>
                    <div class="text-xs text-slate-500 mt-0.5">
                      {{ st.levels[cat.slug]?.total_lulus || 0 }}/{{ st.levels[cat.slug]?.total_sesi || 0 }}
                    </div>
                  </td>
                  <td class="px-3 py-3 text-center text-sm font-semibold text-slate-800 tabular-nums">
                    {{ st.total_lulus }} / {{ st.total_sesi }}
                  </td>
                  <td class="px-3 py-3 text-center text-sm font-bold text-slate-900 tabular-nums">
                    {{ st.rata_skor !== null ? st.rata_skor : '-' }}
                  </td>
                  <td class="px-3 py-3 text-center tabular-nums">
                    <span v-if="st.total_pelanggaran === 0" class="px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-500/15 text-emerald-700">Bersih</span>
                    <span v-else class="px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-500/20 text-amber-700">{{ st.total_pelanggaran }}x</span>
                  </td>
                  <td class="px-4 py-3 text-center">
                    <button @click="selectedStudent = st" class="min-h-[38px] px-3 py-1.5 rounded-lg border border-slate-300 bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-semibold cursor-pointer">
                      Rincian
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- AKTIVITAS SESI TERBARU -->
        <section class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
          <div class="px-5 py-4 border-b border-slate-200 bg-slate-100">
            <h3 class="font-bold text-base text-slate-900">Riwayat Sesi Terbaru dari GiapApp</h3>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
              <thead>
                <tr class="bg-slate-100 border-b border-slate-200 text-xs font-bold text-slate-600 uppercase tracking-wider">
                  <th class="px-4 py-3">Tanggal</th>
                  <th class="px-4 py-3">Siswa &amp; Kelas</th>
                  <th class="px-4 py-3">Kategori &amp; Level</th>
                  <th class="px-4 py-3">Babak 1 Sprint</th>
                  <th class="px-4 py-3 text-center">Skor</th>
                  <th class="px-4 py-3 text-center">Anti-Curang</th>
                  <th class="px-4 py-3 text-center">Status</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="recentSessions.length === 0">
                  <td colspan="7" class="px-4 py-8 text-center text-sm text-slate-500">Belum ada hasil latihan yang tersinkron dari GiapApp.</td>
                </tr>
                <tr v-for="s in recentSessions" :key="s.id" class="border-b border-slate-200 hover:bg-slate-100/70">
                  <td class="px-4 py-3 text-sm text-slate-600 tabular-nums">{{ s.tanggal }}</td>
                  <td class="px-4 py-3">
                    <div class="text-sm font-semibold text-slate-900">{{ s.nama_siswa }}</div>
                    <div class="text-xs text-slate-600">{{ s.nis }} • {{ s.nama_kelas }} ({{ s.shift }})</div>
                  </td>
                  <td class="px-4 py-3 text-sm font-semibold text-slate-800">{{ s.kategori_nama }} • L{{ s.level_angka }}</td>
                  <td class="px-4 py-3 text-sm text-slate-600 tabular-nums">
                    <span v-if="s.sprint_summary" class="inline-flex items-center gap-1">
                      <NavIcon name="bolt" :size="14" class="text-amber-500" />
                      {{ s.sprint_summary.jumlah_benar }}/{{ s.sprint_summary.jumlah_soal }}
                      ({{ ((s.sprint_summary.rata_respon_ms || 0) / 1000).toFixed(1) }} dtk/soal)
                    </span>
                    <span v-else class="text-slate-400">-</span>
                  </td>
                  <td class="px-4 py-3 text-center text-sm font-bold text-slate-900 tabular-nums">
                    {{ s.skor }} <span class="text-xs font-normal text-slate-500">({{ s.jumlah_benar }}/{{ s.jumlah_soal }})</span>
                  </td>
                  <td class="px-4 py-3 text-center tabular-nums">
                    <span v-if="s.pelanggaran_count === 0" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-500/15 text-emerald-700">
                      <NavIcon name="check" :size="12" /> Bersih
                    </span>
                    <span v-else class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-red-500/15 text-red-700">
                      <NavIcon name="alert" :size="12" /> {{ s.pelanggaran_count }}x
                    </span>
                  </td>
                  <td class="px-4 py-3 text-center">
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold"
                      :class="s.status === 'LULUS' ? 'bg-emerald-500/15 text-emerald-700' : 'bg-red-500/15 text-red-700'">
                      {{ s.status }}
                    </span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>
      </template>

      <!-- Modal Rincian Individu Siswa -->
      <div v-if="selectedStudent" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4" @click.self="selectedStudent = null">
        <div class="bg-[#ffffff] border border-slate-200 rounded-2xl max-w-2xl w-full max-h-[85vh] overflow-y-auto p-6 space-y-4">
          <div class="flex items-start justify-between gap-3 border-b border-slate-200 pb-3">
            <div>
              <h3 class="text-base font-bold text-slate-900">{{ selectedStudent.nama }}</h3>
              <p class="text-sm text-slate-600">NIS: {{ selectedStudent.nis }} • {{ selectedStudent.nama_kelas }} • Shift {{ selectedStudent.shift }}</p>
            </div>
            <button @click="selectedStudent = null" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-bold cursor-pointer inline-flex items-center gap-1">
              <NavIcon name="x" :size="14" /> Tutup
            </button>
          </div>

          <div class="grid grid-cols-2 sm:grid-cols-5 gap-2">
            <div v-for="cat in categories" :key="cat.slug" class="p-2.5 rounded-xl border border-slate-200 bg-slate-100 text-center tabular-nums">
              <div class="text-xs font-bold text-slate-600 uppercase">{{ cat.nama }}</div>
              <div class="text-base font-extrabold text-indigo-600 mt-0.5">Level {{ selectedStudent.levels[cat.slug]?.current_level || 1 }}</div>
              <div class="text-xs text-slate-600">Lulus {{ selectedStudent.levels[cat.slug]?.total_lulus || 0 }}x</div>
            </div>
          </div>

          <div>
            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">Riwayat Sesi Terakhir</h4>
            <div v-if="selectedStudent.riwayat.length === 0" class="text-sm text-slate-500 py-4 text-center">Belum ada sesi tercatat.</div>
            <div v-else class="space-y-2">
              <div v-for="r in selectedStudent.riwayat" :key="r.id" class="p-3 rounded-xl border border-slate-200 bg-slate-100 flex items-center justify-between gap-2 text-sm">
                <div>
                  <div class="font-bold text-slate-900">{{ r.kategori_nama }} • Level {{ r.level_angka }}</div>
                  <div class="text-xs text-slate-600 tabular-nums flex flex-wrap items-center gap-1">
                    <span>{{ r.tanggal }} • Benar {{ r.jumlah_benar }}/{{ r.jumlah_soal }}</span>
                    <span v-if="r.sprint_summary" class="inline-flex items-center gap-1">
                      • <NavIcon name="bolt" :size="12" class="text-amber-500" /> Sprint {{ r.sprint_summary.jumlah_benar }}/{{ r.sprint_summary.jumlah_soal }} (Streak {{ r.sprint_summary.streak_tertinggi }})
                    </span>
                  </div>
                </div>
                <div class="text-right tabular-nums">
                  <div class="font-extrabold text-slate-900">{{ r.skor }}</div>
                  <span class="px-2 py-0.5 rounded-full text-xs font-bold" :class="r.status === 'LULUS' ? 'bg-emerald-500/15 text-emerald-700' : 'bg-red-500/15 text-red-700'">
                    {{ r.status }}
                  </span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { computed, reactive, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import NavIcon from '@/Components/NavIcon.vue';

const props = defineProps({
  mode: { type: String, default: 'admin' },
  kelas: { type: Object, default: null },
  classes: { type: Array, default: () => [] },
  categories: { type: Array, default: () => [] },
  filters: { type: Object, default: () => ({ shift: '', id_kelas: '', search: '' }) },
  summary: { type: Object, default: () => ({}) },
  categoryBreakdown: { type: Array, default: () => [] },
  shiftBreakdown: { type: Array, default: () => [] },
  classBreakdown: { type: Array, default: () => [] },
  dailyActivity: { type: Array, default: () => [] },
  highlights: { type: Object, default: null },
  students: { type: Array, default: () => [] },
  recentSessions: { type: Array, default: () => [] },
});

const filterForm = reactive({
  shift: props.filters.shift || '',
  id_kelas: props.filters.id_kelas || '',
  search: props.filters.search || '',
});

const selectedStudent = ref(null);

const pageTitle = computed(() =>
  props.mode === 'walikelas'
    ? `Perkembangan GiapApp — ${props.kelas?.nama_kelas || 'Wali Kelas'}`
    : 'Dashboard Progres GiapApp (Sekolah)'
);

const pageSubtitle = computed(() =>
  props.mode === 'walikelas'
    ? 'Pantau progres level 5 kategori, kecepatan Sprint Numerasi, dan kepatuhan fokus siswa di kelas perwalian'
    : 'Pusat monitoring progres GiapApp lintas shift, kelas, dan 5 kategori latihan harian'
);

const basePath = computed(() =>
  props.mode === 'walikelas' ? '/walikelas/perkembangan-giapapp' : '/admin/perkembangan-giapapp'
);

const participationPct = computed(() => {
  const total = props.summary?.total_siswa || 0;
  const active = props.summary?.siswa_aktif_giap || 0;
  return total > 0 ? Math.round((active / total) * 100) : 0;
});

const passRatePct = computed(() => {
  const total = props.summary?.total_sesi || 0;
  const passed = props.summary?.total_lulus || 0;
  return total > 0 ? Math.round((passed / total) * 100) : 0;
});

const maxDailySesi = computed(() => {
  const vals = (props.dailyActivity || []).map((d) => d.total_sesi || 0);
  return Math.max(1, ...vals);
});

const dayBarHeight = (sesi) => {
  if (!sesi || sesi <= 0) return 4;
  return Math.max(14, Math.round((sesi / maxDailySesi.value) * 100));
};

const hasActiveFilters = computed(() => Boolean(filterForm.shift || filterForm.id_kelas || filterForm.search));

const exportUrl = computed(() => {
  const qs = new URLSearchParams();
  if (filterForm.shift) qs.set('shift', filterForm.shift);
  if (filterForm.id_kelas) qs.set('id_kelas', filterForm.id_kelas);
  if (filterForm.search) qs.set('search', filterForm.search);
  const str = qs.toString();
  return `${basePath.value}/export${str ? `?${str}` : ''}`;
});

function applyFilters() {
  router.get(basePath.value, {
    ...(props.mode === 'admin' && filterForm.shift ? { shift: filterForm.shift } : {}),
    ...(props.mode === 'admin' && filterForm.id_kelas ? { id_kelas: filterForm.id_kelas } : {}),
    ...(filterForm.search ? { search: filterForm.search } : {}),
  }, { preserveState: true, replace: true });
}

function resetFilters() {
  filterForm.shift = '';
  filterForm.id_kelas = '';
  filterForm.search = '';
  applyFilters();
}

function focusClass(idKelas) {
  filterForm.id_kelas = String(idKelas);
  filterForm.shift = '';
  applyFilters();
}
</script>
