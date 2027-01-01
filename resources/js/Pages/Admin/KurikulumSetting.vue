<template>
  <Head title="Mode & Pengaturan Kurikulum" />

  <AppLayout
    title="Mode, Kurikulum & Pengaturan Sistem"
    subtitle="Ubah mode operasional (Sederhana vs Pro), profil kurikulum, identitas sekolah, serta log pembaruan data"
  >
    <section id="pengaturan-tampilan" class="rounded-2xl border border-slate-200 p-5 mb-6" style="background: var(--card)">
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h2 class="font-bold text-slate-900">Pengaturan Tampilan</h2>
          <p class="text-sm text-slate-600 mt-1">Pilih mode terang atau gelap. Pilihan tersimpan otomatis di browser ini, tidak mengubah pengguna lain.</p>
        </div>
        <ThemeToggle inline />
      </div>
    </section>

    <!-- MODE OPERASIONAL SWITCHER (MODE SEDERHANA VS MODE PRO / EXPERT) -->
    <div class="rounded-2xl border border-slate-200 p-5 mb-6" style="background: var(--card)">
      <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
          <div class="flex items-center gap-2">
            <span class="text-xs font-black uppercase tracking-widest text-indigo-400">Mode Operasional LMS</span>
            <span
              class="px-2.5 py-0.5 rounded-full text-[10px] font-black border"
              :class="currentMode === 'SIMPLE'
                ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30'
                : 'bg-indigo-500/15 text-indigo-300 border-indigo-500/30'"
            >
              {{ currentMode === 'SIMPLE' ? '⚡ MODE SEDERHANA AKTIF' : '🚀 MODE PRO / EXPERT AKTIF' }}
            </span>
          </div>
          <p class="text-xs text-slate-600 mt-1 max-w-2xl leading-relaxed">
            Pilih <strong class="text-emerald-300">Mode Sederhana</strong> untuk pengajaran fleksibel (hanya terikat Guru ↔ Kelas ↔ Mapel, bebas waktu, tanpa jadwal &amp; tanpa auto-ALPA, rekap mengajar berdasarkan sesi kelas yang berjalan) atau <strong class="text-indigo-300">Mode Pro / Expert</strong> untuk sistem jadwal mingguan penuh, JP berjalan, piket, &amp; QR.
          </p>
        </div>

        <div v-if="isOwner" class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 lg:w-[430px] flex-shrink-0">
          <button
            type="button"
            @click="switchMode('SIMPLE')"
            :disabled="isSwitchingMode"
            class="p-3.5 rounded-xl border text-left transition-all cursor-pointer"
            :class="currentMode === 'SIMPLE'
              ? 'bg-emerald-500/15 border-emerald-500 text-white shadow-lg shadow-emerald-500/10'
              : 'bg-black/20 border-slate-200 text-slate-600 hover:border-slate-200 hover:text-slate-900'"
          >
            <div class="font-black text-xs flex items-center justify-between">
              <span>⚡ Mode Sederhana</span>
              <span v-if="currentMode === 'SIMPLE'" class="text-emerald-400">●</span>
            </div>
            <div class="text-[10px] mt-1 opacity-80">Bebas jam/hari • Rekap sesi berjalan</div>
          </button>

          <button
            type="button"
            @click="switchMode('PRO')"
            :disabled="isSwitchingMode"
            class="p-3.5 rounded-xl border text-left transition-all cursor-pointer"
            :class="currentMode === 'PRO'
              ? 'bg-indigo-500/20 border-indigo-500 text-white shadow-lg shadow-indigo-500/10'
              : 'bg-black/20 border-slate-200 text-slate-600 hover:border-slate-200 hover:text-slate-900'"
          >
            <div class="font-black text-xs flex items-center justify-between">
              <span>🚀 Mode Pro / Expert</span>
              <span v-if="currentMode === 'PRO'" class="text-indigo-400">●</span>
            </div>
            <div class="text-[10px] mt-1 opacity-80">Terikat Timetable, JP, Piket &amp; QR</div>
          </button>
        </div>
        <div v-else class="px-4 py-2.5 rounded-xl border border-emerald-500/30 bg-emerald-500/10 text-xs font-bold text-emerald-500 flex-shrink-0">
          🔒 Mode Dikunci ke Mode Sederhana oleh Pengelola Utama
        </div>
      </div>

      <!-- Toggle Scan Validasi QR Siswa (Guru Hadir di Kelas) -->
      <div class="mt-4 pt-4 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
          <div class="text-xs font-bold text-slate-900">📱 Wajib Scan QR Siswa untuk Validasi Guru Hadir di Kelas</div>
          <div class="text-[11px] text-slate-600 mt-0.5">
            Jika dimatikan, saat guru menekan <strong>Mulai Mengajar</strong> sesi langsung berstatus <strong>AKTIF</strong> dan guru otomatis tercatat <strong>HADIR</strong> tanpa perlu scan QR siswa.
          </div>
        </div>
        <button
          type="button"
          @click="toggleQrValidation"
          :disabled="isSwitchingMode"
          class="px-4 py-2 rounded-xl text-xs font-black whitespace-nowrap transition-colors"
          :class="requireQrValidation ? 'bg-emerald-600 hover:bg-emerald-500 text-white' : 'bg-slate-200 hover:bg-slate-300 text-slate-800'"
        >
          {{ requireQrValidation ? '✓ Aktif (Wajib Scan QR)' : '✕ Dimatikan (Langsung Hadir)' }}
        </button>
      </div>

      <!-- Momen & Mode Izin Penyusunan Kerangka CP–TP Guru -->
      <div class="mt-4 pt-4 border-t border-slate-200 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="space-y-1">
          <div class="flex items-center gap-2 flex-wrap">
            <span class="text-xs font-bold text-slate-900">Pengaturan Tambah/Edit Elemen CP dari Akun Guru</span>
            <span
              class="px-2 py-0.5 rounded-md text-[10px] font-bold border"
              :class="guruCpEditMode === 'COLLABORATIVE'
                ? 'bg-amber-500/15 text-amber-700 border-amber-500/30'
                : (guruCpEditMode === 'OWN_ONLY' ? 'bg-indigo-500/15 text-indigo-600 border-indigo-500/30' : 'bg-slate-100 text-slate-600 border-slate-300')"
            >
              {{ guruCpEditMode === 'COLLABORATIVE' ? 'KOLABORASI BERSAMA' : (guruCpEditMode === 'OWN_ONLY' ? 'GURU TAMBAH & EDIT MILIK SENDIRI' : 'TERKUNCI (HANYA MATERI & TUGAS)') }}
            </span>
            <span v-if="cpTpCompleteness" class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-indigo-500/15 text-indigo-500 border border-indigo-500/30 tabular-nums">
              {{ cpTpCompleteness.complete_subjects }} / {{ cpTpCompleteness.total_subjects }} Mapel Lengkap
            </span>
          </div>
          <p class="text-[11px] text-slate-600 leading-relaxed max-w-2xl">
            Atur apakah guru bisa menambah Elemen CP langsung dari akunnya. Pada mode <strong>Tambah &amp; Edit Milik Sendiri</strong>, Elemen CP baru bersifat privat milik guru pembuatnya. Setiap penambahan dan perubahan mencatat nama guru pembuat/pengubah beserta riwayat log di Admin.
          </p>
        </div>
        <div class="flex flex-wrap items-center gap-2 flex-shrink-0">
          <select
            v-model="selectedGuruCpMode"
            :disabled="isSwitchingMode"
            class="bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs font-bold text-slate-900 focus:border-indigo-500 outline-none"
          >
            <option value="LOCKED">Terkunci (Hanya Materi &amp; Tugas)</option>
            <option value="OWN_ONLY">Guru Boleh Tambah &amp; Edit Milik Sendiri (Privat)</option>
            <option value="COLLABORATIVE">Kolaborasi Bersama (Global Semua Pengampu)</option>
          </select>
          <div class="flex items-center gap-1.5">
            <input
              v-model="cpTpStartDateInput"
              type="date"
              title="Tanggal mulai dibuka (opsional)"
              class="bg-[#f8fafc] border border-slate-200 rounded-xl px-2.5 py-2 text-xs text-slate-900 focus:border-indigo-500 outline-none"
            />
            <span class="text-xs text-slate-500">s.d.</span>
            <input
              v-model="cpTpDeadlineInput"
              type="date"
              title="Tanggal batas akhir (opsional)"
              class="bg-[#f8fafc] border border-slate-200 rounded-xl px-2.5 py-2 text-xs text-slate-900 focus:border-indigo-500 outline-none"
            />
          </div>
          <button
            type="button"
            @click="saveGuruCpMode"
            :disabled="isSwitchingMode"
            class="px-4 py-2 rounded-xl text-xs font-bold bg-indigo-600 hover:bg-indigo-500 text-white whitespace-nowrap cursor-pointer disabled:opacity-50"
          >
            {{ isSwitchingMode ? 'Menyimpan...' : 'Simpan Izin CP Guru' }}
          </button>
        </div>
      </div>

      <!-- Link Pengisian Bersama (Hanya aktif saat momen dibuka) -->
      <div v-if="sharedCpTpUrl" class="mt-3 rounded-xl border border-slate-200 bg-slate-100 px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="min-w-0">
          <div class="text-[11px] font-bold text-slate-700">
            🔗 Link Pengisian Bersama (Tanpa Login Guru — Terkontrol oleh Tombol Buka/Tutup di Atas)
          </div>
          <div class="text-xs font-mono text-indigo-400 truncate mt-0.5">{{ sharedCpTpUrl }}</div>
        </div>
        <div class="flex items-center gap-2 shrink-0">
          <button
            type="button"
            @click="copySharedUrl"
            class="px-3 py-1.5 rounded-lg text-xs font-bold bg-indigo-600 hover:bg-indigo-500 text-white cursor-pointer"
          >
            {{ copiedSharedUrl ? '✓ Tersalin!' : '📋 Salin Link' }}
          </button>
          <button
            type="button"
            @click="regenerateSharedToken"
            :disabled="isSwitchingMode"
            class="px-3 py-1.5 rounded-lg text-xs font-bold bg-slate-200 hover:bg-slate-300 text-slate-800 cursor-pointer"
          >
            🔄 Ganti Link
          </button>
        </div>
      </div>
    </div>

    <!-- Tabs -->
    <div class="flex flex-wrap gap-2 border-b border-slate-200 mb-6 pb-px">
      <button
        @click="activeTab = 'curriculum'"
        class="px-4 py-2.5 text-xs font-bold uppercase tracking-wider border-b-2 transition-all -mb-px"
        :class="activeTab === 'curriculum' ? 'border-indigo-500 text-indigo-300' : 'border-transparent text-slate-600 hover:text-slate-900'"
      >
        🎓 Profil Kurikulum & Terminologi
      </button>
      <button
        @click="activeTab = 'school'"
        class="px-4 py-2.5 text-xs font-bold uppercase tracking-wider border-b-2 transition-all -mb-px"
        :class="activeTab === 'school' ? 'border-indigo-500 text-indigo-300' : 'border-transparent text-slate-600 hover:text-slate-900'"
      >
        🏫 Identitas Sekolah & Opsi Master
      </button>
      <button
        @click="activeTab = 'sync'"
        class="px-4 py-2.5 text-xs font-bold uppercase tracking-wider border-b-2 transition-all -mb-px"
        :class="activeTab === 'sync' ? 'border-amber-500 text-amber-300' : 'border-transparent text-slate-600 hover:text-slate-900'"
      >
        📋 Sinkronisasi &amp; Log Data
      </button>
    </div>

    <!-- TAB 1: PROFIL KURIKULUM -->
    <div v-if="activeTab === 'curriculum'" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <!-- Preset Cards -->
      <div class="lg:col-span-1 space-y-3">
        <div class="text-xs font-bold text-slate-600 uppercase tracking-wider mb-2">Pilih Profil Kurikulum</div>
        <div
          v-for="prof in profiles"
          :key="prof.id"
          @click="selectProfile(prof)"
          class="rounded-2xl border p-4 cursor-pointer transition-all"
          :class="selectedProfileId === prof.id
            ? 'border-indigo-500 bg-indigo-500/10 shadow-lg shadow-indigo-500/10'
            : 'border-slate-200 bg-slate-100 hover:border-slate-200'"
        >
          <div class="flex items-center justify-between mb-1">
            <span class="font-bold text-sm text-slate-900">{{ prof.name }}</span>
            <span
              v-if="prof.is_active"
              class="px-2 py-0.5 rounded-full bg-emerald-500/20 text-emerald-400 border border-emerald-500/30 text-[10px] font-bold"
            >
              Aktif
            </span>
          </div>
          <p class="text-[11px] text-slate-600 leading-relaxed">{{ prof.description }}</p>
        </div>
      </div>

      <!-- Editor Terminologi -->
      <div class="lg:col-span-2 rounded-2xl border border-slate-200 p-6" style="background: var(--card)">
        <h3 class="font-black text-base text-slate-900 mb-1">Sesuaikan Istilah & Label Kurikulum</h3>
        <p class="text-xs text-slate-600 mb-5">
          Perubahan label di bawah akan langsung memperbarui tampilan di halaman Guru, Penilaian, dan Rapor tanpa mengubah kode program.
        </p>

        <form @submit.prevent="submitProfile" class="space-y-4">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Nama Profil Kurikulum</label>
              <input v-model="profileForm.name" type="text" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2 text-sm text-slate-900" />
            </div>
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Badge Kurikulum (Sidebar/Header)</label>
              <input v-model="profileForm.terminology.curriculum_badge" type="text" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2 text-sm text-slate-900" />
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Label Level 1 (CP / KI)</label>
              <input v-model="profileForm.terminology.elemen_label" type="text" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900" />
            </div>
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Label Level 2 (ATP / Silabus)</label>
              <input v-model="profileForm.terminology.atp_label" type="text" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900" />
            </div>
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Label Level 3 (TP / KD)</label>
              <input v-model="profileForm.terminology.tp_label" type="text" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900" />
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Label Modul / Bab</label>
              <input v-model="profileForm.terminology.bab_label" type="text" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900" />
            </div>
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Label Sub-Materi</label>
              <input v-model="profileForm.terminology.sub_materi_label" type="text" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900" />
            </div>
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Label Aktivitas</label>
              <input v-model="profileForm.terminology.aktivitas_label" type="text" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900" />
            </div>
          </div>

          <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Label Formatif</label>
              <input v-model="profileForm.terminology.formatif_label" type="text" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900" />
            </div>
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Label Sumatif</label>
              <input v-model="profileForm.terminology.sumatif_label" type="text" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900" />
            </div>
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Singkatan Tengah (STS/PTS)</label>
              <input v-model="profileForm.terminology.sts_short" type="text" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900 font-mono" />
            </div>
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Singkatan Akhir (SAS/PAS)</label>
              <input v-model="profileForm.terminology.sas_short" type="text" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900 font-mono" />
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Nama Panjang Ujian Tengah</label>
              <input v-model="profileForm.terminology.sts_label" type="text" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900" />
            </div>
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Nama Panjang Ujian Akhir</label>
              <input v-model="profileForm.terminology.sas_label" type="text" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900" />
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Label Semester Ganjil</label>
              <input v-model="profileForm.semester_labels.GANJIL" type="text" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900" />
            </div>
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Label Semester Genap</label>
              <input v-model="profileForm.semester_labels.GENAP" type="text" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900" />
            </div>
          </div>

          <div class="pt-4 border-t border-slate-200 flex justify-end">
            <button type="submit" :disabled="profileForm.processing" class="px-6 py-2.5 bg-indigo-600 hover:bg-indigo-500 rounded-xl text-xs font-bold text-white shadow-lg shadow-indigo-500/20 disabled:opacity-50">
              {{ profileForm.processing ? 'Menyimpan...' : 'Aktifkan & Simpan Profil Kurikulum' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- TAB 2: IDENTITAS SEKOLAH & OPSI MASTER -->
    <div v-if="activeTab === 'school'" class="max-w-3xl rounded-2xl border border-slate-200 p-6" style="background: var(--card)">
      <h3 class="font-black text-base text-slate-900 mb-1">Pengaturan Sekolah, Periode & Opsi Dropdown Master</h3>
      <p class="text-xs text-slate-600 mb-6">
        Atur nama sekolah, tahun ajaran aktif, KKM default, serta daftar tingkat/jurusan/kategori mapel yang dipakai di seluruh UI Admin.
      </p>

      <form @submit.prevent="submitSchool" class="space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div class="sm:col-span-2">
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Nama Sekolah / Cabang</label>
            <input v-model="schoolForm.branch_name" type="text" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900" />
          </div>
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Jenjang</label>
            <input v-model="schoolForm.school_level" type="text" required placeholder="SD/SMP/SMA/SMK" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900" />
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Tahun Ajaran Aktif</label>
            <input v-model="schoolForm.academic_year" type="text" required placeholder="2026/2027" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 font-mono" />
          </div>
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Semester Aktif</label>
            <select v-model="schoolForm.active_semester" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900">
              <option value="GANJIL">GANJIL</option>
              <option value="GENAP">GENAP</option>
            </select>
          </div>
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">KKM Default Global</label>
            <input v-model.number="schoolForm.default_kkm" type="number" min="0" max="100" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 font-mono" />
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Domain Email Akun Siswa</label>
            <input v-model="schoolForm.student_email_domain" type="text" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs text-slate-900 font-mono" />
          </div>
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Domain Email Akun Guru</label>
            <input v-model="schoolForm.teacher_email_domain" type="text" required class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs text-slate-900 font-mono" />
          </div>
        </div>

        <div>
          <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Opsi Tingkat (pisahkan dengan koma)</label>
          <input v-model="tingkatText" type="text" placeholder="X, XI, XII" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs text-slate-900" />
        </div>

        <div>
          <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Opsi Jurusan / Peminatan (pisahkan dengan koma)</label>
          <input v-model="jurusanText" type="text" placeholder="UMUM, TJKT, PPLG, AKL, MPLB" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs text-slate-900" />
        </div>

        <div>
          <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Opsi Kategori Mata Pelajaran (pisahkan dengan koma)</label>
          <input v-model="kategoriText" type="text" placeholder="Umum, Kejuruan, Muatan Lokal, Pilihan" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs text-slate-900" />
        </div>

        <div>
          <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Mode Default Pembaruan Data Eksternal</label>
          <select v-model="schoolForm.default_sync_mode" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900">
            <option value="FULL_REPLACE">Reset Penuh — Bersihkan &amp; sesuaikan seluruh jadwal/alokasi dengan data terbaru (Default)</option>
            <option value="REPLACE_SITAB_ONLY">Perbarui Terpilih — Hanya perbarui data sinkronisasi sebelumnya</option>
            <option value="MERGE_SAFE">Gabung Data — Tambahkan/perbarui tanpa menghapus data lama</option>
          </select>
        </div>

        <div class="pt-4 border-t border-slate-200 flex justify-end">
          <button type="submit" :disabled="schoolForm.processing" class="px-6 py-2.5 bg-indigo-600 hover:bg-indigo-500 rounded-xl text-xs font-bold text-white disabled:opacity-50">
            {{ schoolForm.processing ? 'Menyimpan...' : 'Simpan Pengaturan Sekolah' }}
          </button>
        </div>
      </form>

      <!-- PROFIL KOP SEKOLAH, PENGESAHAN & CUT-OFF RAPOR -->
      <form @submit.prevent="submitReportSettings" class="rounded-2xl border border-slate-200 p-6 space-y-5 mt-6" style="background: var(--card)">
        <div>
          <h3 class="font-black text-base text-slate-900 mb-1">Profil Kop Resmi, Kepala Sekolah &amp; Jadwal Cetak KHS/Rapor</h3>
          <p class="text-xs text-slate-600">
            Data ini dicetak pada Rapor Bayangan (KHS STS) dan Rapor Akhir Semester. Watermark Rapor otomatis menggunakan logo kop sekolah.
          </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Nama Resmi Sekolah (Baris 1 Kop)</label>
            <input v-model="reportForm.school_official_name" type="text" placeholder="SEKOLAH MENENGAH KEJURUAN 11 MARET" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500" />
          </div>
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Nama Singkat Sekolah (Baris 2 / Identitas Rapor)</label>
            <input v-model="reportForm.school_sub_name" type="text" placeholder="SMK 11 MARET" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500" />
          </div>
          <div class="md:col-span-2">
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Alamat Lengkap Kop Sekolah</label>
            <input v-model="reportForm.school_address" type="text" placeholder="Jl. Raya Imam Bonjol Telaga Sakinah, Telaga Murni, Cikarang Barat, Kab. Bekasi" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500" />
          </div>
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Nomor Telepon Kop</label>
            <input v-model="reportForm.school_phone" type="text" placeholder="(021) 89110523" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500" />
          </div>
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Kota Penerbitan Rapor</label>
            <input v-model="reportForm.report_city" type="text" placeholder="Bekasi" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500" />
          </div>
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Nama Lengkap &amp; Gelar Kepala Sekolah</label>
            <input v-model="reportForm.principal_name" type="text" placeholder="REZA PATRIOTA PUTRA, S.Kom" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500" />
          </div>
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">NIP / NUPTK Kepala Sekolah (Opsional)</label>
            <input v-model="reportForm.principal_nip" type="text" placeholder="-" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500" />
          </div>
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Tanggal Terbit KHS STS</label>
            <input v-model="reportForm.sts_issue_date" type="date" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500" />
          </div>
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Batas Cut-off Absen KHS STS (dari SI-Absen)</label>
            <input v-model="reportForm.sts_attendance_cutoff_date" type="date" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500" />
          </div>
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Tanggal Terbit Rapor Akhir Semester</label>
            <input v-model="reportForm.sas_issue_date" type="date" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500" />
          </div>
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Batas Cut-off Absen Rapor Akhir</label>
            <input v-model="reportForm.sas_attendance_cutoff_date" type="date" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500" />
          </div>
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Sumber Nilai KHS STS (Rapor Bayangan)</label>
            <select v-model="reportForm.khs_score_source" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500">
              <option value="SKEMA_AKTIF">Skema Aktif GradingService (Rapor Bayangan / TP+STS)</option>
              <option value="MURNI_STS">Murni Nilai Ujian STS Saja</option>
            </select>
          </div>
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Default Sumber Deskripsi CP Rapor Akhir</label>
            <select v-model="reportForm.rapor_cp_mode" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-indigo-500">
              <option value="CP_SEMESTER">Ambil Poin CP Semester (Seperti Format Cetak Resmi)</option>
              <option value="TP_PERSONAL">Gaya Personal per Siswa (TP Tertinggi &amp; Perlu Penguatan)</option>
            </select>
          </div>
          <div class="md:col-span-2">
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Logo Kiri Kop KHS (Opsional — contoh Logo Yayasan / Tut Wuri)</label>
            <input type="file" accept="image/*" @change="(e) => reportForm.left_logo = e.target.files?.[0] || null" class="w-full text-xs text-slate-700" />
          </div>
        </div>

        <div class="flex justify-end">
          <button type="submit" :disabled="reportForm.processing" class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold disabled:opacity-50">
            {{ reportForm.processing ? 'Menyimpan...' : 'Simpan Profil Kop & Jadwal Cetak' }}
          </button>
        </div>
      </form>

      <!-- PEMETAAN BIDANG, PROGRAM & KONSENTRASI KEAHLIAN -->
      <div class="rounded-2xl border border-slate-200 p-6 space-y-4 mt-6" style="background: var(--card)">
        <div>
          <h3 class="font-black text-base text-slate-900 mb-1">Pemetaan Keahlian Resmi (Bidang, Program, Konsentrasi Keahlian)</h3>
          <p class="text-xs text-slate-600">
            Mengubah kode jurusan singkat di kelas (mis. <code class="font-mono">TJKT</code> atau <code class="font-mono">TKJ</code>) menjadi nama resmi Kemdikbud saat mencetak KHS &amp; Rapor.
          </p>
        </div>

        <form @submit.prevent="submitVocationalProgram" class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Kode Jurusan *</label>
            <input v-model="vpForm.kode_jurusan" type="text" required placeholder="TJKT" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900 outline-none focus:border-indigo-500" />
          </div>
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Bidang Keahlian *</label>
            <input v-model="vpForm.bidang_keahlian" type="text" required placeholder="Teknologi dan Rekayasa" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900 outline-none focus:border-indigo-500" />
          </div>
          <div>
            <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Program Keahlian *</label>
            <input v-model="vpForm.program_keahlian" type="text" required placeholder="Teknik Jaringan Komputer dan Telekomunikasi" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900 outline-none focus:border-indigo-500" />
          </div>
          <div class="flex gap-2">
            <div class="flex-1">
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1">Konsentrasi Keahlian *</label>
              <input v-model="vpForm.konsentrasi_keahlian" type="text" required placeholder="Teknik Komputer dan Jaringan" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-900 outline-none focus:border-indigo-500" />
            </div>
            <button type="submit" :disabled="vpForm.processing" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold self-end">
              Simpan
            </button>
          </div>
        </form>

        <div v-if="vocationalPrograms && vocationalPrograms.length" class="overflow-x-auto border border-slate-200 rounded-xl">
          <table class="w-full text-left text-xs">
            <thead>
              <tr class="bg-slate-100 border-b border-slate-200 text-slate-600 uppercase text-[10px]">
                <th class="px-3 py-2">Kode</th>
                <th class="px-3 py-2">Bidang Keahlian</th>
                <th class="px-3 py-2">Program Keahlian</th>
                <th class="px-3 py-2">Konsentrasi Keahlian</th>
                <th class="px-3 py-2 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="vp in vocationalPrograms" :key="vp.id" class="border-b border-slate-200">
                <td class="px-3 py-2 font-mono font-bold">{{ vp.kode_jurusan }}</td>
                <td class="px-3 py-2">{{ vp.bidang_keahlian }}</td>
                <td class="px-3 py-2">{{ vp.program_keahlian }}</td>
                <td class="px-3 py-2">{{ vp.konsentrasi_keahlian }}</td>
                <td class="px-3 py-2 text-right">
                  <button type="button" @click="deleteVocationalProgram(vp.id)" class="text-rose-600 hover:underline font-semibold">Hapus</button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- TAB 3: SINKRONISASI & LOG DATA -->
    <div v-if="activeTab === 'sync'" class="space-y-6">
      <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-1 space-y-4">
          <div class="rounded-2xl border border-slate-200 p-5 space-y-3" style="background: var(--card)">
            <div class="font-bold text-sm text-slate-900">Pengaturan API Sinkronisasi</div>
            <div class="text-xs text-slate-600">
              Endpoint Penerima Data:
              <div class="mt-1 p-2 rounded-lg bg-black/30 font-mono text-[11px] text-indigo-300 break-all">POST {{ syncEndpoint }}</div>
            </div>
            <div class="text-xs flex items-center justify-between">
              <span class="text-slate-600">Status Bearer Token:</span>
              <span :class="sitabTokenConfigured ? 'text-emerald-400 font-bold' : 'text-rose-400 font-bold'">
                {{ sitabTokenConfigured ? (sitabTokenFromEnv ? 'Aktif (dari .env)' : 'Aktif') : 'Belum Diatur' }}
              </span>
            </div>

            <form @submit.prevent="submitSitabToken" class="pt-3 border-t border-slate-200 space-y-2.5">
              <div class="flex items-center justify-between">
                <label class="text-[11px] uppercase font-bold text-slate-700">Bearer Token API</label>
                <button
                  type="button"
                  @click="generateRandomToken"
                  class="text-[10px] font-bold text-amber-300 hover:text-amber-200 underline"
                >
                  + Buat Token Baru
                </button>
              </div>
              <div class="flex gap-1.5">
                <input
                  v-model="tokenForm.sitab_api_key"
                  :type="showToken ? 'text' : 'password'"
                  placeholder="Masukkan token otorisasi API..."
                  class="flex-1 bg-[#f8fafc] border border-slate-200 rounded-xl px-3 py-2 text-xs font-mono text-slate-900 outline-none focus:border-indigo-500"
                />
                <button
                  type="button"
                  @click="showToken = !showToken"
                  class="px-2.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-100 text-xs text-slate-700"
                  :title="showToken ? 'Sembunyikan' : 'Lihat Token'"
                >
                  {{ showToken ? '🙈' : '👁️' }}
                </button>
              </div>
              <p v-if="sitabTokenFromEnv" class="text-[10px] text-amber-300">
                Catatan: Token di file `.env` sedang aktif dan diprioritaskan.
              </p>
              <button
                type="submit"
                :disabled="tokenForm.processing"
                class="w-full py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold disabled:opacity-50"
              >
                {{ tokenForm.processing ? 'Menyimpan...' : '🔑 Simpan Token API' }}
              </button>
            </form>
            <div class="text-xs flex items-center justify-between pt-2 border-t border-slate-200">
              <span class="text-slate-600">Mode Default:</span>
              <span class="px-2 py-0.5 rounded bg-indigo-500/20 text-indigo-300 font-mono font-bold text-[10px]">
                {{ formatModeLabel(setting.default_sync_mode) }}
              </span>
            </div>
          </div>
        </div>

        <div class="lg:col-span-2 rounded-2xl border border-slate-200 p-6" style="background: var(--card)">
          <h3 class="font-black text-base text-slate-900 mb-1">Impor Payload Data Master &amp; Jadwal (JSON)</h3>
          <p class="text-xs text-slate-600 mb-4">
            Tempelkan data format JSON untuk memperbarui daftar guru, kelas, mata pelajaran, alokasi mengajar, dan jadwal secara sekaligus.
          </p>

          <form @submit.prevent="submitSitabImport" class="space-y-4">
            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Mode Pemrosesan Data</label>
              <select v-model="sitabForm.sync_mode" class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900">
                <option value="FULL_REPLACE">Reset Penuh (Default — Bersihkan semua jadwal &amp; alokasi lama, ganti dengan data baru)</option>
                <option value="REPLACE_SITAB_ONLY">Perbarui Terpilih (Hanya timpa data hasil impor sebelumnya)</option>
                <option value="MERGE_SAFE">Gabung Data (Tambah/perbarui tanpa menghapus data lama)</option>
              </select>
            </div>

            <div>
              <label class="block text-[11px] uppercase font-bold text-slate-600 mb-1.5">Payload JSON</label>
              <textarea
                v-model="sitabForm.payload_json"
                rows="7"
                required
                placeholder='{"teachers": [...], "classes": [...], "subjects": [...], "teacher_subjects": [...], "class_subjects": [...], "timetable": [...]}'
                class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl p-3.5 text-xs font-mono text-slate-800 focus:border-amber-500 outline-none"
              ></textarea>
            </div>

            <div class="flex justify-end">
              <button type="submit" :disabled="sitabForm.processing" class="px-6 py-2.5 bg-amber-600 hover:bg-amber-500 rounded-xl text-xs font-bold text-white disabled:opacity-50">
                {{ sitabForm.processing ? 'Memproses...' : '📥 Proses Impor Data' }}
              </button>
            </div>
          </form>
        </div>
      </div>

      <!-- RIWAYAT LOG SINKRONISASI & PEMBARUAN DATA -->
      <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
        <div class="px-6 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 bg-white/[0.02]">
          <div>
            <h3 class="font-black text-sm text-slate-900">📜 Riwayat Log Sinkronisasi &amp; Pembaruan Data</h3>
            <p class="text-[11px] text-slate-600">Catatan aktivitas masuknya data master &amp; jadwal melalui API maupun impor JSON</p>
          </div>
          <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-[11px] font-mono text-slate-700">
            {{ (syncLogs || []).length }} aktivitas tercatat
          </span>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-left">
            <thead>
              <tr class="border-b border-slate-200 bg-black/25">
                <th class="px-5 py-3 text-[10px] font-bold text-slate-600 uppercase tracking-wider">Waktu</th>
                <th class="px-5 py-3 text-[10px] font-bold text-slate-600 uppercase tracking-wider">Jalur</th>
                <th class="px-5 py-3 text-[10px] font-bold text-slate-600 uppercase tracking-wider">Mode</th>
                <th class="px-5 py-3 text-[10px] font-bold text-slate-600 uppercase tracking-wider">Rincian Data Diproses</th>
                <th class="px-5 py-3 text-[10px] font-bold text-slate-600 uppercase tracking-wider">Status &amp; Catatan</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!syncLogs || syncLogs.length === 0">
                <td colspan="5" class="px-5 py-10 text-center text-xs text-slate-500">
                  Belum ada riwayat log sinkronisasi atau impor data yang tercatat.
                </td>
              </tr>
              <tr
                v-for="log in syncLogs"
                :key="log.id"
                class="border-b border-slate-200 hover:bg-white/[0.02] transition-colors text-xs"
              >
                <td class="px-5 py-3.5 whitespace-nowrap">
                  <div class="font-mono text-slate-900 font-semibold">{{ formatDateTime(log.created_at) }}</div>
                  <div v-if="log.ip_address" class="text-[10px] text-slate-500 font-mono">IP: {{ log.ip_address }}</div>
                </td>
                <td class="px-5 py-3.5 whitespace-nowrap">
                  <span class="px-2 py-0.5 rounded bg-indigo-500/15 text-indigo-300 border border-indigo-500/25 text-[10px] font-bold">
                    {{ log.channel === 'JSON_MANUAL' ? 'Impor JSON' : 'API Sinkronisasi' }}
                  </span>
                </td>
                <td class="px-5 py-3.5 whitespace-nowrap">
                  <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-mono text-[10px] font-bold">
                    {{ formatModeLabel(log.mode) }}
                  </span>
                </td>
                <td class="px-5 py-3.5">
                  <div v-if="log.status === 'SUCCESS'" class="flex flex-wrap gap-1.5 text-[11px]">
                    <span class="px-2 py-0.5 rounded bg-emerald-500/10 text-emerald-300 font-semibold">{{ log.teachers_count }} Guru</span>
                    <span class="px-2 py-0.5 rounded bg-sky-500/10 text-sky-300 font-semibold">{{ log.classes_count }} Kelas</span>
                    <span class="px-2 py-0.5 rounded bg-violet-500/10 text-violet-300 font-semibold">{{ log.subjects_count }} Mapel</span>
                    <span class="px-2 py-0.5 rounded bg-amber-500/10 text-amber-300 font-semibold">{{ log.allocations_count }} Alokasi</span>
                    <span class="px-2 py-0.5 rounded bg-indigo-500/10 text-indigo-300 font-semibold">{{ log.timetables_count }} Slot Jadwal</span>
                  </div>
                  <span v-else class="text-slate-500 italic">Tidak ada perubahan data</span>
                </td>
                <td class="px-5 py-3.5">
                  <div class="flex items-center gap-2 mb-0.5">
                    <span
                      class="px-2 py-0.5 rounded-full text-[10px] font-black border"
                      :class="log.status === 'SUCCESS'
                        ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30'
                        : 'bg-rose-500/15 text-rose-400 border-rose-500/30'"
                    >
                      {{ log.status === 'SUCCESS' ? 'BERHASIL' : (log.status === 'UNAUTHORIZED' ? 'TOKEN DITOLAK' : 'GAGAL') }}
                    </span>
                  </div>
                  <div class="text-[11px] text-slate-600">{{ log.notes }}</div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue';
import { Head, useForm, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';

const props = defineProps({
  setting: Object,
  profiles: Array,
  vocationalPrograms: { type: Array, default: () => [] },
  sitabTokenConfigured: Boolean,
  sitabTokenFromEnv: Boolean,
  sitabApiKey: String,
  syncEndpoint: String,
  syncLogs: Array,
  cpTpCompleteness: Object,
  sharedCpTpUrl: String,
});

const showToken = ref(false);
const tokenForm = useForm({
  sitab_api_key: props.sitabApiKey || '',
});

const generateRandomToken = () => {
  const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
  let res = 'lms_sync_';
  for (let i = 0; i < 28; i++) {
    res += chars.charAt(Math.floor(Math.random() * chars.length));
  }
  tokenForm.sitab_api_key = res;
  showToken.value = true;
};

const formatModeLabel = (mode) => {
  if (mode === 'FULL_REPLACE') return 'Reset Penuh';
  if (mode === 'REPLACE_SITAB_ONLY') return 'Perbarui Terpilih';
  if (mode === 'MERGE_SAFE') return 'Gabung Data';
  return mode || 'Reset Penuh';
};

const formatDateTime = (dt) => {
  if (!dt) return '-';
  try {
    return new Date(dt).toLocaleString('id-ID', {
      day: '2-digit',
      month: 'short',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
      second: '2-digit',
    });
  } catch {
    return dt;
  }
};

const submitSitabToken = () => {
  tokenForm.post('/admin/kurikulum-setting/sitab-token', { preserveScroll: true });
};

const page = usePage();
const isOwner = computed(() => !!page.props.auth?.user?.is_owner);
const activeTab = ref('curriculum');
const isSwitchingMode = ref(false);
const currentMode = computed(() => props.setting?.operation_mode || 'PRO');
const requireQrValidation = computed(() => props.setting?.require_student_qr_validation !== false && props.setting?.require_student_qr_validation !== 0);
const allowGlobalCpTpEdit = computed(() => !!props.setting?.allow_global_cp_tp_edit);
const guruCpEditMode = computed(() => props.setting?.guru_cp_edit_mode || (allowGlobalCpTpEdit.value ? 'COLLABORATIVE' : 'LOCKED'));
const selectedGuruCpMode = ref(guruCpEditMode.value);
const cpTpStartDateInput = ref(props.setting?.global_cp_tp_start_date || '');
const cpTpDeadlineInput = ref(props.setting?.global_cp_tp_deadline || '');
const copiedSharedUrl = ref(false);

const saveGuruCpMode = () => {
  isSwitchingMode.value = true;
  router.post('/admin/kurikulum-setting/mode', {
    operation_mode: currentMode.value,
    guru_cp_edit_mode: selectedGuruCpMode.value,
    global_cp_tp_start_date: cpTpStartDateInput.value || null,
    global_cp_tp_deadline: cpTpDeadlineInput.value || null,
  }, {
    preserveScroll: true,
    onFinish: () => { isSwitchingMode.value = false; },
  });
};

const copySharedUrl = () => {
  if (!props.sharedCpTpUrl) return;
  navigator.clipboard?.writeText(props.sharedCpTpUrl);
  copiedSharedUrl.value = true;
  setTimeout(() => { copiedSharedUrl.value = false; }, 2000);
};

const regenerateSharedToken = () => {
  isSwitchingMode.value = true;
  router.post('/admin/kurikulum-setting/mode', {
    operation_mode: currentMode.value,
    regenerate_shared_token: true,
  }, {
    preserveScroll: true,
    onFinish: () => { isSwitchingMode.value = false; },
  });
};

const toggleGlobalCpTp = () => {
  isSwitchingMode.value = true;
  router.post('/admin/kurikulum-setting/mode', {
    operation_mode: currentMode.value,
    allow_global_cp_tp_edit: !allowGlobalCpTpEdit.value,
    global_cp_tp_start_date: cpTpStartDateInput.value || null,
    global_cp_tp_deadline: cpTpDeadlineInput.value || null,
  }, {
    preserveScroll: true,
    onFinish: () => { isSwitchingMode.value = false; },
  });
};

const toggleQrValidation = () => {
  isSwitchingMode.value = true;
  router.post('/admin/kurikulum-setting/mode', {
    operation_mode: currentMode.value,
    require_student_qr_validation: !requireQrValidation.value,
  }, {
    preserveScroll: true,
    onFinish: () => { isSwitchingMode.value = false; },
  });
};

const switchMode = (mode) => {
  if (currentMode.value === mode) return;
  isSwitchingMode.value = true;
  router.post('/admin/kurikulum-setting/mode', { operation_mode: mode }, {
    preserveScroll: true,
    onFinish: () => { isSwitchingMode.value = false; },
  });
};

const activeProfile = (props.profiles || []).find((p) => p.is_active) || props.profiles?.[0];
const selectedProfileId = ref(activeProfile?.id || null);

const profileForm = useForm({
  profile_id: activeProfile?.id || '',
  name: activeProfile?.name || '',
  description: activeProfile?.description || '',
  terminology: { ...(activeProfile?.terminology || {}) },
  semester_labels: {
    GANJIL: activeProfile?.semester_labels?.GANJIL || 'Semester Ganjil',
    GENAP: activeProfile?.semester_labels?.GENAP || 'Semester Genap',
  },
});

const selectProfile = (prof) => {
  selectedProfileId.value = prof.id;
  profileForm.profile_id = prof.id;
  profileForm.name = prof.name;
  profileForm.description = prof.description || '';
  profileForm.terminology = { ...(prof.terminology || {}) };
  profileForm.semester_labels = {
    GANJIL: prof.semester_labels?.GANJIL || 'Semester Ganjil',
    GENAP: prof.semester_labels?.GENAP || 'Semester Genap',
  };
};

const submitProfile = () => {
  profileForm.post('/admin/kurikulum-setting/profile', { preserveScroll: true });
};

const tingkatText = ref((props.setting?.tingkat_options || ['X', 'XI', 'XII']).join(', '));
const jurusanText = ref((props.setting?.jurusan_options || ['UMUM']).join(', '));
const kategoriText = ref((props.setting?.kategori_mapel_options || ['Umum', 'Kejuruan']).join(', '));

const schoolForm = useForm({
  branch_name: props.setting?.branch_name || 'LMS 11 Maret',
  school_level: props.setting?.school_level || 'SMK',
  academic_year: props.setting?.academic_year || '2026/2027',
  active_semester: props.setting?.active_semester || 'GANJIL',
  default_kkm: props.setting?.default_kkm ?? 75,
  student_email_domain: props.setting?.student_email_domain || 'smk11maret.sch.id',
  teacher_email_domain: props.setting?.teacher_email_domain || 'guru.lms.com',
  tingkat_options: [],
  jurusan_options: [],
  kategori_mapel_options: [],
  default_sync_mode: props.setting?.default_sync_mode || 'MERGE_SAFE',
});

const parseCsvList = (str, fallback) => {
  const arr = str.split(',').map((s) => s.trim()).filter(Boolean);
  return arr.length ? arr : fallback;
};

const submitSchool = () => {
  schoolForm.tingkat_options = parseCsvList(tingkatText.value, ['X', 'XI', 'XII']);
  schoolForm.jurusan_options = parseCsvList(jurusanText.value, ['UMUM']);
  schoolForm.kategori_mapel_options = parseCsvList(kategoriText.value, ['Umum']);
  schoolForm.post('/admin/kurikulum-setting/school', { preserveScroll: true });
};

const sitabForm = useForm({
  sync_mode: props.setting?.default_sync_mode || 'MERGE_SAFE',
  payload_json: '',
});

const reportForm = useForm({
  school_official_name: props.setting?.school_official_name || 'SEKOLAH MENENGAH KEJURUAN 11 MARET',
  school_sub_name: props.setting?.school_sub_name || props.setting?.branch_name || 'SMK 11 MARET',
  school_address: props.setting?.school_address || 'Jl. Raya Imam Bonjol Telaga Sakinah, Telaga Murni, Cikarang Barat, Kab. Bekasi',
  school_phone: props.setting?.school_phone || '(021) 89110523',
  report_city: props.setting?.report_city || 'Bekasi',
  principal_name: props.setting?.principal_name || '',
  principal_nip: props.setting?.principal_nip || '',
  sts_issue_date: props.setting?.sts_issue_date || '',
  sts_attendance_cutoff_date: props.setting?.sts_attendance_cutoff_date || '',
  sas_issue_date: props.setting?.sas_issue_date || '',
  sas_attendance_cutoff_date: props.setting?.sas_attendance_cutoff_date || '',
  khs_score_source: props.setting?.khs_score_source || 'SKEMA_AKTIF',
  rapor_cp_mode: props.setting?.rapor_cp_mode || 'CP_SEMESTER',
  left_logo: null,
});

const submitReportSettings = () => {
  reportForm.post('/admin/kurikulum-setting/report-profile', {
    forceFormData: true,
    preserveScroll: true,
  });
};

const vpForm = useForm({
  kode_jurusan: '',
  bidang_keahlian: '',
  program_keahlian: '',
  konsentrasi_keahlian: '',
});

const submitVocationalProgram = () => {
  vpForm.post('/admin/kurikulum-setting/vocational-programs', {
    preserveScroll: true,
    onSuccess: () => vpForm.reset(),
  });
};

const deleteVocationalProgram = (id) => {
  if (confirm('Hapus pemetaan jurusan ini?')) {
    router.delete(`/admin/kurikulum-setting/vocational-programs/${id}`, { preserveScroll: true });
  }
};

const submitSitabImport = () => {
  sitabForm.post('/admin/kurikulum-setting/sitab-import', { preserveScroll: true });
};
</script>
