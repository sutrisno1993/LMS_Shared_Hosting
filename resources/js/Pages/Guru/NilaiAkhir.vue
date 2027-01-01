<template>
  <Head title="Kelola Nilai & Rapor" />

  <AppLayout
    title="Kelola Nilai & Rapor"
    subtitle="Kelola penilaian Formatif harian, STS, SAS, dan kalkulasi otomatis Nilai Rapor"
    :navigation="navigation"
  >
    <template #topbar-actions>
      <!-- Dropdown Pilih Mapel -->
      <div class="flex items-center gap-1.5 sm:gap-2 mr-2 sm:mr-3">
        <label class="text-xs text-slate-500 font-semibold uppercase hidden sm:inline">Mapel:</label>
        <select v-model="filterForm.id_mapel" @change="onMapelFilterChange" class="bg-[#ffffff] border border-slate-200 rounded-lg px-2 py-1.5 sm:px-3 text-xs sm:text-sm text-slate-900 outline-none focus:border-indigo-500 max-w-[200px] sm:max-w-[240px]">
          <option v-for="mapel in mapelList" :key="mapel.id_mapel" :value="mapel.id_mapel">
            {{ mapel.nama_mapel }}
          </option>
        </select>
      </div>

      <!-- Dropdown Pilih Kelas (difilter berdasarkan alokasi mapel terpilih) -->
      <div class="flex items-center gap-1.5 sm:gap-2 mr-2 sm:mr-3">
        <label class="text-xs text-slate-500 font-semibold uppercase hidden sm:inline">Kelas:</label>
        <select v-model="filterForm.id_kelas" @change="onKelasFilterChange" class="bg-[#ffffff] border border-slate-200 rounded-lg px-2 py-1.5 sm:px-3 text-xs sm:text-sm text-slate-900 outline-none focus:border-indigo-500">
          <option v-for="cls in filteredKelasList" :key="cls.id_kelas" :value="cls.id_kelas">
            {{ cls.nama_kelas }}
          </option>
        </select>
      </div>

      <button
        type="button"
        @click="exportOfficialExcel('BAYANGAN')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold mr-1.5 disabled:opacity-40"
        title="Download Daftar Nilai Mid Semester / Rapor Bayangan (10% Absensi + 60% NH + 30% PTS)"
      >
        📥 Rapor Bayangan
      </button>
      <button
        type="button"
        @click="exportOfficialExcel('AKHIR')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold mr-2 disabled:opacity-40"
        title="Download Daftar Nilai Akhir Semester (60% NH + 15% PTS + 25% PAS)"
      >
        📥 Rapor Akhir
      </button>

      <button
        type="button"
        @click="downloadNilaiExcel"
        class="px-3 py-1.5 sm:px-4 sm:py-2 bg-emerald-600 hover:bg-emerald-500 text-white rounded-lg text-xs font-bold transition-colors shadow-sm flex items-center gap-1.5 cursor-pointer"
      >
        <span>📥</span>
        <span class="hidden sm:inline">Download Nilai (.xlsx)</span>
        <span class="sm:hidden">Excel</span>
      </button>
    </template>

    <!-- PERINGATAN TIMELINE PENGISIAN PTS / PAS -->
    <div v-if="ptsTimeline?.warning || pasTimeline?.warning" class="mb-4 space-y-2">
      <div v-if="ptsTimeline?.warning" class="rounded-xl border border-amber-500/40 bg-amber-500/10 px-4 py-2.5 text-xs font-semibold text-amber-500">
        ⚠️ {{ ptsTimeline.warning }}
      </div>
      <div v-if="pasTimeline?.warning" class="rounded-xl border border-amber-500/40 bg-amber-500/10 px-4 py-2.5 text-xs font-semibold text-amber-500">
        ⚠️ {{ pasTimeline.warning }}
      </div>
    </div>

    <div class="space-y-6">
      
      <!-- Top Stats & Info Banner -->
      <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
        <div class="rounded-2xl border border-slate-200 p-4 bg-slate-100">
          <div class="text-[10px] font-bold text-slate-500 uppercase tracking-widest">KKM Mapel Aktif</div>
          <div class="mt-2 text-2xl font-black text-slate-900">{{ kkm }}</div>
          <div class="text-xs text-indigo-400 mt-1">Ditetapkan oleh Sekolah</div>
        </div>

        <div class="rounded-2xl border border-slate-200 p-4 bg-slate-100">
          <div class="text-[10px] font-bold text-slate-500 uppercase tracking-widest">Total Siswa</div>
          <div class="mt-2 text-2xl font-black text-slate-900">
            {{ midSemesterData?.students?.length || 0 }} <span class="text-xs font-normal text-slate-600">Siswa</span>
          </div>
          <div class="text-xs text-emerald-400 mt-1">✓ Terdaftar aktif di Kelas</div>
        </div>

        <div class="rounded-2xl border border-slate-200 p-4 bg-slate-100">
          <div class="text-[10px] font-bold text-slate-500 uppercase tracking-widest">Skema Penilaian Aktif</div>
          <div class="mt-2 text-sm font-extrabold text-indigo-500">
            {{ endWeights.skema_penilaian === 'KOMBINASI_TP_SAS' ? 'Kombinasi Sumatif TP + SAS' : 'Murni 100% Rata-Rata TP' }}
          </div>
          <div class="text-xs text-slate-600 mt-1">Formatif &amp; Absensi terpisah (0%)</div>
        </div>

        <div class="rounded-2xl border border-slate-200 p-4 bg-slate-100">
          <div class="text-[10px] font-bold text-slate-500 uppercase tracking-widest">Status Pengajuan Rapor</div>
          <div class="mt-2 text-sm font-extrabold text-slate-900">
            {{ currentReportApprovalStatus }}
          </div>
          <div class="text-xs text-slate-600 mt-1">Kebijakan {{ endWeights.policy_version || '2026.1-KM' }}</div>
        </div>
      </div>

      <!-- MAIN TABS NAVIGATION -->
      <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-px">
        <button
        type="button"
        @click="exportOfficialExcel('BAYANGAN')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold mr-1.5 disabled:opacity-40"
        title="Download Daftar Nilai Mid Semester / Rapor Bayangan (10% Absensi + 60% NH + 30% PTS)"
      >
        📥 Rapor Bayangan
      </button>
      <button
        type="button"
        @click="exportOfficialExcel('AKHIR')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold mr-2 disabled:opacity-40"
        title="Download Daftar Nilai Akhir Semester (60% NH + 15% PTS + 25% PAS)"
      >
        📥 Rapor Akhir
      </button>

      <button 
          v-for="tab in ['formatif', 'sts', 'sas', 'akhir']" 
          :key="tab"
          @click="activeTab = tab"
          :class="[
            'px-5 py-3 text-xs font-bold uppercase tracking-wider border-b-2 transition-all -mb-px',
            activeTab === tab 
              ? 'border-indigo-500 text-indigo-400 font-extrabold'
              : 'border-transparent text-slate-600 hover:text-slate-900 hover:border-slate-200'
          ]"
        >
          📂 {{ getTabLabel(tab) }}
        </button>
      </div>

      <!-- TAB 1: NILAI FORMATIF -->
      <div v-if="activeTab === 'formatif'" class="space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="text-sm font-bold text-slate-800">Daftar Asesmen Formatif (Harian)</h3>
          <button
        type="button"
        @click="exportOfficialExcel('BAYANGAN')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold mr-1.5 disabled:opacity-40"
        title="Download Daftar Nilai Mid Semester / Rapor Bayangan (10% Absensi + 60% NH + 30% PTS)"
      >
        📥 Rapor Bayangan
      </button>
      <button
        type="button"
        @click="exportOfficialExcel('AKHIR')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold mr-2 disabled:opacity-40"
        title="Download Daftar Nilai Akhir Semester (60% NH + 15% PTS + 25% PAS)"
      >
        📥 Rapor Akhir
      </button>

      <button @click="openCreateAssessmentModal" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 rounded-xl text-xs font-bold text-white transition-all">
            + Tambah Formatif
          </button>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          <div v-for="asm in formatifAssessments" :key="asm.id_assessment" class="rounded-2xl border border-slate-200 p-5 bg-slate-100 hover:border-indigo-500/30 transition-all flex flex-col justify-between">
            <div class="space-y-2">
              <div class="flex justify-between items-start">
                <span class="px-2 py-0.5 rounded-full text-[9px] font-bold bg-indigo-500/10 text-indigo-400 border border-indigo-500/20">
                  {{ asm.bentuk_asesmen }}
                </span>
                <span class="text-[10px] text-slate-500">{{ asm.tanggal || '-' }}</span>
              </div>
              <h4 class="font-bold text-slate-900 text-sm">{{ asm.nama_asesmen }}</h4>
              <p class="text-xs text-slate-600 line-clamp-2">{{ asm.deskripsi || 'Tidak ada deskripsi.' }}</p>
              
              <div class="space-y-1">
                <span class="block text-[8px] font-bold text-slate-500 uppercase tracking-widest">TP yang diukur:</span>
                <div class="flex flex-wrap gap-1">
                  <span v-for="tp in asm.learning_objectives" :key="tp.id_tp" class="px-2 py-0.5 rounded-md text-[8px] font-mono bg-slate-100 text-slate-700">
                    {{ tp.kode_tp }}
                  </span>
                </div>
              </div>
            </div>

            <div class="flex gap-2 mt-4 border-t border-slate-200 pt-3">
              <button
        type="button"
        @click="exportOfficialExcel('BAYANGAN')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold mr-1.5 disabled:opacity-40"
        title="Download Daftar Nilai Mid Semester / Rapor Bayangan (10% Absensi + 60% NH + 30% PTS)"
      >
        📥 Rapor Bayangan
      </button>
      <button
        type="button"
        @click="exportOfficialExcel('AKHIR')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold mr-2 disabled:opacity-40"
        title="Download Daftar Nilai Akhir Semester (60% NH + 15% PTS + 25% PAS)"
      >
        📥 Rapor Akhir
      </button>

      <button @click="openInputScorePanel(asm)" class="flex-1 px-3 py-1.5 bg-indigo-500/10 hover:bg-indigo-500/20 border border-indigo-500/20 rounded-lg text-xs font-bold text-indigo-400 transition-colors">
                📝 Input Nilai
              </button>
              <button
        type="button"
        @click="exportOfficialExcel('BAYANGAN')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold mr-1.5 disabled:opacity-40"
        title="Download Daftar Nilai Mid Semester / Rapor Bayangan (10% Absensi + 60% NH + 30% PTS)"
      >
        📥 Rapor Bayangan
      </button>
      <button
        type="button"
        @click="exportOfficialExcel('AKHIR')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold mr-2 disabled:opacity-40"
        title="Download Daftar Nilai Akhir Semester (60% NH + 15% PTS + 25% PAS)"
      >
        📥 Rapor Akhir
      </button>

      <button @click="deleteAssessment(asm.id_assessment)" class="px-3 py-1.5 bg-rose-500/10 hover:bg-rose-500/20 border border-rose-500/20 rounded-lg text-xs font-bold text-rose-400 transition-colors">
                🗑️
              </button>
            </div>
          </div>

          <div v-if="formatifAssessments.length === 0" class="col-span-full py-12 rounded-2xl border border-dashed border-slate-200 text-center text-xs text-slate-500">
            Belum ada asesmen formatif yang dibuat untuk semester/kelas ini.
          </div>
        </div>
      </div>

      <!-- TAB 2: NILAI STS -->
      <div v-if="activeTab === 'sts'" class="space-y-4">
        <div class="flex items-center justify-between">
          <div>
            <h3 class="text-sm font-bold text-slate-800">Input Nilai Sumatif Tengah Semester (STS)</h3>
            <p class="text-xs text-slate-600">STS hanya diinput satu kali dalam semester aktif.</p>
          </div>
          <button
        type="button"
        @click="exportOfficialExcel('BAYANGAN')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold mr-1.5 disabled:opacity-40"
        title="Download Daftar Nilai Mid Semester / Rapor Bayangan (10% Absensi + 60% NH + 30% PTS)"
      >
        📥 Rapor Bayangan
      </button>
      <button
        type="button"
        @click="exportOfficialExcel('AKHIR')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold mr-2 disabled:opacity-40"
        title="Download Daftar Nilai Akhir Semester (60% NH + 15% PTS + 25% PAS)"
      >
        📥 Rapor Akhir
      </button>

      <button @click="saveStsScores" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 rounded-xl text-xs font-bold text-white transition-all shadow-md">
            Simpan Nilai STS
          </button>
        </div>

        <div class="rounded-2xl border border-slate-200 overflow-hidden bg-[#ffffff]">
          <table class="w-full text-left border-collapse">
            <thead>
              <tr class="bg-slate-100 border-b border-slate-200">
                <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase w-12 text-center">No</th>
                <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase">Nama Siswa</th>
                <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase w-48 text-center bg-indigo-500/5">Nilai STS (0-100)</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(student, idx) in stsForm.students" :key="student.id_siswa" class="border-b border-slate-200">
                <td class="px-4 py-3 text-sm text-slate-500 text-center">{{ idx + 1 }}</td>
                <td class="px-4 py-3">
                  <div class="text-sm font-semibold text-slate-900">{{ student.nama }}</div>
                  <div class="text-[10px] text-slate-500">{{ student.nis }}</div>
                </td>
                <td class="p-0 bg-indigo-500/5 relative">
                  <input 
                    v-model.number="student.nilai" 
                    type="number" min="0" max="100" 
                    class="w-full h-12 bg-transparent text-center text-sm font-bold text-indigo-300 outline-none focus:bg-indigo-500/10"
                    placeholder="-"
                  />
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- TAB 3: NILAI SAS -->
      <div v-if="activeTab === 'sas'" class="space-y-4">
        <div class="flex items-center justify-between">
          <div>
            <h3 class="text-sm font-bold text-slate-800">Input Nilai Sumatif Akhir Semester (SAS)</h3>
            <p class="text-xs text-slate-600">SAS hanya diinput satu kali pada akhir semester.</p>
          </div>
          <button
        type="button"
        @click="exportOfficialExcel('BAYANGAN')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold mr-1.5 disabled:opacity-40"
        title="Download Daftar Nilai Mid Semester / Rapor Bayangan (10% Absensi + 60% NH + 30% PTS)"
      >
        📥 Rapor Bayangan
      </button>
      <button
        type="button"
        @click="exportOfficialExcel('AKHIR')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold mr-2 disabled:opacity-40"
        title="Download Daftar Nilai Akhir Semester (60% NH + 15% PTS + 25% PAS)"
      >
        📥 Rapor Akhir
      </button>

      <button @click="saveSasScores" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 rounded-xl text-xs font-bold text-white transition-all shadow-md">
            Simpan Nilai SAS
          </button>
        </div>

        <div class="rounded-2xl border border-slate-200 overflow-hidden bg-[#ffffff]">
          <table class="w-full text-left border-collapse">
            <thead>
              <tr class="bg-slate-100 border-b border-slate-200">
                <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase w-12 text-center">No</th>
                <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase">Nama Siswa</th>
                <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase w-48 text-center bg-indigo-500/5">Nilai SAS (0-100)</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(student, idx) in sasForm.students" :key="student.id_siswa" class="border-b border-slate-200">
                <td class="px-4 py-3 text-sm text-slate-500 text-center">{{ idx + 1 }}</td>
                <td class="px-4 py-3">
                  <div class="text-sm font-semibold text-slate-900">{{ student.nama }}</div>
                  <div class="text-[10px] text-slate-500">{{ student.nis }}</div>
                </td>
                <td class="p-0 bg-indigo-500/5 relative">
                  <input 
                    v-model.number="student.nilai" 
                    type="number" min="0" max="100" 
                    class="w-full h-12 bg-transparent text-center text-sm font-bold text-indigo-300 outline-none focus:bg-indigo-500/10"
                    placeholder="-"
                  />
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- TAB 4: REKAP NILAI AKHIR (AUTOMATED) -->
      <div v-if="activeTab === 'akhir'" class="space-y-4">
        <!-- Sub-phase tabs -->
        <div class="flex gap-2">
          <button
        type="button"
        @click="exportOfficialExcel('BAYANGAN')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold mr-1.5 disabled:opacity-40"
        title="Download Daftar Nilai Mid Semester / Rapor Bayangan (10% Absensi + 60% NH + 30% PTS)"
      >
        📥 Rapor Bayangan
      </button>
      <button
        type="button"
        @click="exportOfficialExcel('AKHIR')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold mr-2 disabled:opacity-40"
        title="Download Daftar Nilai Akhir Semester (60% NH + 15% PTS + 25% PAS)"
      >
        📥 Rapor Akhir
      </button>

      <button 
            @click="activeSubPhase = 'mid'" 
            :class="[
              'px-4 py-1.5 rounded-lg text-xs font-bold transition-all',
              activeSubPhase === 'mid' 
                ? 'bg-indigo-500/20 border border-indigo-500 text-indigo-300' 
                : 'bg-slate-100 border border-slate-200 text-slate-600 hover:bg-slate-100'
            ]"
          >
            Rapor Tengah Semester (STS)
          </button>
          <button
        type="button"
        @click="exportOfficialExcel('BAYANGAN')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold mr-1.5 disabled:opacity-40"
        title="Download Daftar Nilai Mid Semester / Rapor Bayangan (10% Absensi + 60% NH + 30% PTS)"
      >
        📥 Rapor Bayangan
      </button>
      <button
        type="button"
        @click="exportOfficialExcel('AKHIR')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold mr-2 disabled:opacity-40"
        title="Download Daftar Nilai Akhir Semester (60% NH + 15% PTS + 25% PAS)"
      >
        📥 Rapor Akhir
      </button>

      <button 
            @click="activeSubPhase = 'end'" 
            :class="[
              'px-4 py-1.5 rounded-lg text-xs font-bold transition-all',
              activeSubPhase === 'end' 
                ? 'bg-indigo-500/20 border border-indigo-500 text-indigo-300' 
                : 'bg-slate-100 border border-slate-200 text-slate-600 hover:bg-slate-100'
            ]"
          >
            Rapor Akhir Semester (SAS)
          </button>
        </div>

        <div v-if="activeSubPhase === 'mid'" class="space-y-2">
          <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600 bg-slate-100 border border-slate-200 p-3.5 rounded-xl">
            <span>
              ⚙️ <strong>Kebijakan Tengah Semester:</strong>
              {{ midWeights.skema_penilaian === 'KOMBINASI_TP_SAS'
                ? `Rata-Rata Sumatif TP (${midWeights.bobot_sumatif_tp ?? 70}%) + STS (${midWeights.bobot_sts ?? 30}%)`
                : '100% Rata-Rata Seluruh Nilai Sumatif TP' }}
            </span>
            <span class="text-slate-500">Kehadiran &amp; Formatif dipantau terpisah (0% nilai akademik)</span>
          </div>

          <div class="rounded-2xl border border-slate-200 overflow-hidden bg-[#ffffff] shadow-sm">
            <table class="w-full text-left border-collapse">
              <thead>
                <tr class="bg-slate-100 border-b border-slate-200">
                  <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase w-12 text-center">No</th>
                  <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase">Nama Siswa</th>
                  <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase text-center w-32">Kehadiran<br/><span class="text-slate-500">(Info)</span></th>
                  <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase text-center w-32">Formatif<br/><span class="text-slate-500">(Info 0%)</span></th>
                  <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase text-center w-36">Rata Sumatif TP</th>
                  <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase text-center w-28">STS</th>
                  <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase text-center w-36 bg-indigo-500/10">Nilai Rapor</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(student, idx) in midSemesterData?.students" :key="student.id_siswa" class="border-b border-slate-200 hover:bg-slate-100">
                  <td class="px-4 py-3 text-sm text-slate-500 text-center">{{ idx + 1 }}</td>
                  <td class="px-4 py-3">
                    <div class="text-sm font-semibold text-slate-900">{{ student.nama }}</div>
                    <div class="text-[10px] text-slate-500">{{ student.nis }}</div>
                  </td>
                  <td class="px-4 py-3 text-center font-mono text-xs text-slate-600">{{ student.absensi }}%</td>
                  <td class="px-4 py-3 text-center font-mono text-xs text-slate-600">{{ student.formatif ?? '-' }}</td>
                  <td class="px-4 py-3 text-center font-mono text-sm font-bold text-indigo-500">
                    {{ student.rata_tp ?? 'Belum dinilai' }}
                    <span class="block text-[9px] font-sans font-semibold" :class="student.is_final ? 'text-emerald-500' : 'text-amber-500'">
                      {{ student.label_kelengkapan }}
                    </span>
                  </td>
                  <td class="px-4 py-3 text-center font-mono text-sm text-purple-500">{{ student.sts ?? '-' }}</td>
                  <td
                    class="px-4 py-3 text-center bg-indigo-500/10 font-black text-base text-slate-900 border-l border-slate-200"
                    :class="student.nilai_rapor !== null && student.nilai_rapor < kkm ? 'bg-amber-500/10 text-amber-500' : ''"
                  >
                    {{ student.nilai_rapor ?? 'Belum dinilai' }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div v-if="activeSubPhase === 'end'" class="space-y-3">
          <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600 bg-slate-100 border border-slate-200 p-3.5 rounded-xl">
            <div>
              ⚙️ <strong>Kebijakan Akhir Semester:</strong>
              {{ endWeights.skema_penilaian === 'KOMBINASI_TP_SAS'
                ? `Rata-Rata Sumatif TP (${endWeights.bobot_sumatif_tp ?? 70}%) + STS (${endWeights.bobot_sts ?? 0}%) + SAS (${endWeights.bobot_sas ?? 30}%)`
                : '100% Rata-Rata Seluruh Nilai Sumatif TP' }}
            </div>
            <div class="flex flex-wrap gap-2">
              <button
        type="button"
        @click="exportOfficialExcel('BAYANGAN')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold mr-1.5 disabled:opacity-40"
        title="Download Daftar Nilai Mid Semester / Rapor Bayangan (10% Absensi + 60% NH + 30% PTS)"
      >
        📥 Rapor Bayangan
      </button>
      <button
        type="button"
        @click="exportOfficialExcel('AKHIR')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold mr-2 disabled:opacity-40"
        title="Download Daftar Nilai Akhir Semester (60% NH + 15% PTS + 25% PAS)"
      >
        📥 Rapor Akhir
      </button>

      <button
                type="button"
                :disabled="raporForm.processing || currentReportApprovalStatus === 'DIKUNCI'"
                @click="saveRaporSubmission('DRAFT')"
                class="px-3.5 py-1.5 rounded-xl text-xs font-bold bg-slate-200 text-slate-800 hover:bg-slate-300 disabled:opacity-50 cursor-pointer"
              >
                💾 Simpan Draf Deskripsi
              </button>
              <button
        type="button"
        @click="exportOfficialExcel('BAYANGAN')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold mr-1.5 disabled:opacity-40"
        title="Download Daftar Nilai Mid Semester / Rapor Bayangan (10% Absensi + 60% NH + 30% PTS)"
      >
        📥 Rapor Bayangan
      </button>
      <button
        type="button"
        @click="exportOfficialExcel('AKHIR')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold mr-2 disabled:opacity-40"
        title="Download Daftar Nilai Akhir Semester (60% NH + 15% PTS + 25% PAS)"
      >
        📥 Rapor Akhir
      </button>

      <button
                type="button"
                :disabled="raporForm.processing || currentReportApprovalStatus === 'DIKUNCI'"
                @click="saveRaporSubmission('DITINJAU')"
                class="px-3.5 py-1.5 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white disabled:opacity-50 cursor-pointer"
              >
                📨 Ajukan Finalisasi Rapor
              </button>
            </div>
          </div>

          <div class="rounded-2xl border border-slate-200 overflow-hidden bg-[#ffffff] shadow-sm">
            <table class="w-full text-left border-collapse">
              <thead>
                <tr class="bg-slate-100 border-b border-slate-200">
                  <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase w-10 text-center">No</th>
                  <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase min-w-[170px]">Nama Siswa</th>
                  <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase text-center w-32">Rata Sumatif TP</th>
                  <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase text-center w-20">SAS</th>
                  <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase text-center w-28 bg-indigo-500/10">Nilai Rapor</th>
                  <th class="px-4 py-3 text-[10px] font-bold text-slate-600 uppercase min-w-[260px]">Deskripsi Capaian Kompetensi (Ditinjau Guru)</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(student, idx) in endSemesterData?.students" :key="student.id_siswa" class="border-b border-slate-200 hover:bg-slate-100 align-top">
                  <td class="px-4 py-3 text-sm text-slate-500 text-center">{{ idx + 1 }}</td>
                  <td class="px-4 py-3">
                    <div class="text-sm font-semibold text-slate-900">{{ student.nama }}</div>
                    <div class="text-[10px] text-slate-500">{{ student.nis }}</div>
                  </td>
                  <td class="px-4 py-3 text-center font-mono text-sm font-bold text-indigo-500">
                    {{ student.rata_tp ?? 'Belum dinilai' }}
                    <span class="block text-[9px] font-sans font-semibold" :class="student.is_final ? 'text-emerald-500' : 'text-amber-500'">
                      {{ student.label_kelengkapan }}
                    </span>
                  </td>
                  <td class="px-4 py-3 text-center font-mono text-sm text-emerald-500">{{ student.sas ?? '-' }}</td>
                  <td
                    class="px-4 py-3 text-center bg-indigo-500/10 font-black text-base text-slate-900 border-l border-slate-200"
                    :class="student.nilai_rapor !== null && student.nilai_rapor < kkm ? 'bg-amber-500/10 text-amber-500' : ''"
                  >
                    {{ student.nilai_rapor ?? 'Belum dinilai' }}
                  </td>
                  <td class="px-4 py-2.5">
                    <textarea
                      v-model="raporDescriptions[student.id_siswa]"
                      :disabled="currentReportApprovalStatus === 'DIKUNCI'"
                      rows="2"
                      class="w-full bg-slate-100 border border-slate-200 rounded-lg px-2.5 py-1.5 text-xs text-slate-900 disabled:opacity-60"
                    ></textarea>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

    </div>

    <!-- MODAL 1: BUAT/EDIT ASESMEN FORMATIF -->
    <div v-if="showAssessmentModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
      <div class="bg-[#f1f5f9] border border-slate-200 rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl animate-in fade-in zoom-in-95 duration-200">
        <div class="px-6 py-4 border-b border-slate-200 flex justify-between items-center">
          <h3 class="font-bold text-slate-900 text-sm">➕ Tambah Asesmen Formatif</h3>
          <button
        type="button"
        @click="exportOfficialExcel('BAYANGAN')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold mr-1.5 disabled:opacity-40"
        title="Download Daftar Nilai Mid Semester / Rapor Bayangan (10% Absensi + 60% NH + 30% PTS)"
      >
        📥 Rapor Bayangan
      </button>
      <button
        type="button"
        @click="exportOfficialExcel('AKHIR')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold mr-2 disabled:opacity-40"
        title="Download Daftar Nilai Akhir Semester (60% NH + 15% PTS + 25% PAS)"
      >
        📥 Rapor Akhir
      </button>

      <button @click="showAssessmentModal = false" class="text-slate-600 hover:text-slate-900 transition-colors">✕</button>
        </div>
        
        <form @submit.prevent="submitAssessmentForm" class="p-6 space-y-4">
          <div>
            <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1.5">Nama Asesmen</label>
            <input v-model="asmForm.nama_asesmen" type="text" placeholder="E.g., Tugas 1 Jaringan..." class="w-full bg-slate-100 border border-slate-200 rounded-xl px-4 py-2 text-sm text-slate-900 focus:border-indigo-500 outline-none" required />
          </div>

          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1.5">Bentuk Asesmen</label>
              <select v-model="asmForm.bentuk_asesmen" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-4 py-2 text-sm text-slate-900 focus:border-indigo-500 outline-none">
                <option value="Tugas">Tugas</option>
                <option value="Quiz">Quiz</option>
                <option value="Observasi">Observasi</option>
                <option value="Praktik">Praktik</option>
                <option value="Diskusi">Diskusi</option>
                <option value="Presentasi">Presentasi</option>
                <option value="Portofolio">Portofolio</option>
              </select>
            </div>
            <div>
              <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1.5">Bab Terkait</label>
              <select v-model="asmForm.id_bab" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-4 py-2 text-sm text-slate-900 focus:border-indigo-500 outline-none" required>
                <option v-for="bab in babs" :key="bab.id_bab" :value="bab.id_bab">
                  Bab {{ bab.urutan }}: {{ bab.nama_bab }}
                </option>
              </select>
            </div>
          </div>

          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1.5">Tanggal Pelaksanaan</label>
              <input v-model="asmForm.tanggal" type="date" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-4 py-2 text-sm text-slate-900 focus:border-indigo-500 outline-none" />
            </div>
            <div>
              <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1.5">Status</label>
              <select v-model="asmForm.status" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-4 py-2 text-sm text-slate-900 focus:border-indigo-500 outline-none">
                <option value="DRAFT">DRAFT</option>
                <option value="AKTIF">AKTIF</option>
                <option value="SELESAI">SELESAI</option>
              </select>
            </div>
          </div>

          <div>
            <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1.5">Tujuan Pembelajaran (TP) yang Diukur</label>
            <div class="flex flex-wrap gap-2 max-h-24 overflow-y-auto pr-1">
              <label v-for="tp in tps" :key="tp.id_tp" class="flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-slate-200 bg-slate-100 text-xs text-slate-700 cursor-pointer select-none">
                <input type="checkbox" :value="tp.id_tp" v-model="asmForm.tp_ids" class="rounded border-slate-200 text-indigo-600 focus:ring-indigo-500" />
                <span>{{ tp.kode_tp }}</span>
              </label>
            </div>
          </div>

          <div>
            <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1.5">Deskripsi / Catatan</label>
            <textarea v-model="asmForm.deskripsi" rows="2" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-4 py-2 text-sm text-slate-900 focus:border-indigo-500 outline-none resize-none"></textarea>
          </div>

          <div class="flex justify-end gap-2 border-t border-slate-200 pt-4">
            <button
        type="button"
        @click="exportOfficialExcel('BAYANGAN')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold mr-1.5 disabled:opacity-40"
        title="Download Daftar Nilai Mid Semester / Rapor Bayangan (10% Absensi + 60% NH + 30% PTS)"
      >
        📥 Rapor Bayangan
      </button>
      <button
        type="button"
        @click="exportOfficialExcel('AKHIR')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold mr-2 disabled:opacity-40"
        title="Download Daftar Nilai Akhir Semester (60% NH + 15% PTS + 25% PAS)"
      >
        📥 Rapor Akhir
      </button>

      <button type="button" @click="showAssessmentModal = false" class="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 hover:text-slate-900 transition-colors">Batal</button>
            <button
        type="button"
        @click="exportOfficialExcel('BAYANGAN')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold mr-1.5 disabled:opacity-40"
        title="Download Daftar Nilai Mid Semester / Rapor Bayangan (10% Absensi + 60% NH + 30% PTS)"
      >
        📥 Rapor Bayangan
      </button>
      <button
        type="button"
        @click="exportOfficialExcel('AKHIR')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold mr-2 disabled:opacity-40"
        title="Download Daftar Nilai Akhir Semester (60% NH + 15% PTS + 25% PAS)"
      >
        📥 Rapor Akhir
      </button>

      <button type="submit" class="px-5 py-2 bg-indigo-600 hover:bg-indigo-500 rounded-xl text-xs font-bold text-white transition-colors">Simpan Asesmen</button>
          </div>
        </form>
      </div>
    </div>

    <div v-if="showScorePanel" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
      <div class="bg-[#f1f5f9] border border-slate-200 rounded-2xl w-full max-w-5xl overflow-hidden shadow-2xl animate-in fade-in zoom-in-95 duration-200">
        <div class="px-6 py-4 border-b border-slate-200 flex justify-between items-center bg-slate-100">
          <div>
            <h3 class="font-bold text-slate-900 text-sm">📝 Input Nilai Formatif</h3>
            <p class="text-[10px] text-indigo-400 font-semibold">{{ activeAsm?.nama_asesmen }}</p>
          </div>
          <button
        type="button"
        @click="exportOfficialExcel('BAYANGAN')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold mr-1.5 disabled:opacity-40"
        title="Download Daftar Nilai Mid Semester / Rapor Bayangan (10% Absensi + 60% NH + 30% PTS)"
      >
        📥 Rapor Bayangan
      </button>
      <button
        type="button"
        @click="exportOfficialExcel('AKHIR')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold mr-2 disabled:opacity-40"
        title="Download Daftar Nilai Akhir Semester (60% NH + 15% PTS + 25% PAS)"
      >
        📥 Rapor Akhir
      </button>

      <button @click="showScorePanel = false" class="text-slate-600 hover:text-slate-900 transition-colors">✕</button>
        </div>
        
        <form @submit.prevent="submitScoreForm" class="flex flex-col h-[500px]">
          <div class="flex-1 overflow-y-auto p-6 space-y-3 custom-scrollbar">
            <table class="w-full border-collapse text-left">
              <thead>
                <tr class="border-b border-slate-200 pb-2">
                  <th class="text-[10px] font-bold text-slate-600 uppercase w-12 text-center pb-2">No</th>
                  <th class="text-[10px] font-bold text-slate-600 uppercase pb-2">Nama Siswa</th>
                  <th class="text-[10px] font-bold text-slate-600 uppercase w-32 text-center pb-2 bg-indigo-500/5">Nilai (0-100)</th>
                  <th class="text-[10px] font-bold text-slate-600 uppercase pb-2 pl-4">Catatan / Keterangan</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(student, idx) in scoreForm.students" :key="student.id_siswa" class="border-b border-slate-200">
                  <td class="py-2.5 text-xs text-slate-500 text-center">{{ idx + 1 }}</td>
                  <td class="py-2.5">
                    <div class="text-xs font-bold text-slate-800">{{ student.nama }}</div>
                    <div class="text-[9px] text-slate-500">{{ student.nis }}</div>
                  </td>
                  <td class="p-0 bg-indigo-500/5 relative">
                    <input 
                      v-model.number="student.nilai" 
                      type="number" min="0" max="100" 
                      class="w-full h-10 bg-transparent text-center text-xs font-bold text-indigo-300 outline-none"
                      placeholder="-"
                    />
                  </td>
                  <td class="p-0 pl-4">
                    <input 
                      v-model="student.catatan" 
                      type="text" 
                      class="w-full bg-transparent border-none outline-none text-xs text-slate-700"
                      placeholder="Tulis catatan jika ada..."
                    />
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div class="px-6 py-4 border-t border-slate-200 bg-slate-100 flex justify-end gap-2 shrink-0">
            <button
        type="button"
        @click="exportOfficialExcel('BAYANGAN')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold mr-1.5 disabled:opacity-40"
        title="Download Daftar Nilai Mid Semester / Rapor Bayangan (10% Absensi + 60% NH + 30% PTS)"
      >
        📥 Rapor Bayangan
      </button>
      <button
        type="button"
        @click="exportOfficialExcel('AKHIR')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold mr-2 disabled:opacity-40"
        title="Download Daftar Nilai Akhir Semester (60% NH + 15% PTS + 25% PAS)"
      >
        📥 Rapor Akhir
      </button>

      <button type="button" @click="showScorePanel = false" class="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 hover:text-slate-900 transition-colors">Batal</button>
            <button
        type="button"
        @click="exportOfficialExcel('BAYANGAN')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold mr-1.5 disabled:opacity-40"
        title="Download Daftar Nilai Mid Semester / Rapor Bayangan (10% Absensi + 60% NH + 30% PTS)"
      >
        📥 Rapor Bayangan
      </button>
      <button
        type="button"
        @click="exportOfficialExcel('AKHIR')"
        :disabled="!officialGrades || officialGrades.length === 0"
        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold mr-2 disabled:opacity-40"
        title="Download Daftar Nilai Akhir Semester (60% NH + 15% PTS + 25% PAS)"
      >
        📥 Rapor Akhir
      </button>

      <button type="submit" class="px-5 py-2 bg-indigo-600 hover:bg-indigo-500 rounded-xl text-xs font-bold text-white transition-colors shadow-lg shadow-indigo-500/20">
              Simpan Semua Nilai
            </button>
          </div>
        </form>
      </div>
    </div>

  </AppLayout>
</template>

<script setup>
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ref, watch, onMounted, computed } from 'vue';
import * as XLSX from 'xlsx';
import AppLayout from '@/Layouts/AppLayout.vue';

const page = usePage();
const terms = computed(() => page.props.app?.curriculum?.terminology || {
  sts_short: 'STS',
  sas_short: 'SAS',
});
const midWeights = computed(() => props.midSemesterData?.config || {
  bobot_formatif: 60,
  bobot_sts: 30,
  bobot_absensi: 10,
});
const endWeights = computed(() => props.endSemesterData?.config || {
  bobot_formatif: 60,
  bobot_sts: 15,
  bobot_sas: 25,
  bobot_absensi: 0,
});

const props = defineProps({
  kelasList: Array,
  mapelList: Array,
  allocationsByMapel: { type: Object, default: () => ({}) },
  selectedKelas: [String, Number],
  selectedMapel: [String, Number],
  midSemesterData: Object,
  endSemesterData: Object,
  officialGrades: { type: Array, default: () => [] },
  ptsTimeline: { type: Object, default: () => ({}) },
  pasTimeline: { type: Object, default: () => ({}) },
  kkm: Number,
  assessments: Array,
  babs: Array,
  tps: Array,
  classSubjectId: Number,
  reportCards: Object,
});

const exportOfficialExcel = (mode) => {
  const wb = XLSX.utils.book_new();
  const rows = (props.officialGrades || []).map((r, i) => {
    if (mode === 'BAYANGAN') {
      return {
        No: i + 1,
        NIS: r.nis,
        NISN: r.nisn || '-',
        'Nama Siswa': r.nama_siswa,
        'Absensi (10%)': r.absensi,
        'NH (60%)': r.nh,
        'PTS (30%)': r.pts,
        'NR (Rapor Bayangan)': r.nr_bayangan,
      };
    }
    return {
      No: i + 1,
      NIS: r.nis,
      NISN: r.nisn || '-',
      'Nama Siswa': r.nama_siswa,
      'NH (60%)': r.nh,
      'PTS (15%)': r.pts,
      'PAS (25%)': r.pas,
      'NR (Nilai Rapor)': r.nr_akhir,
    };
  });
  const ws = XLSX.utils.json_to_sheet(rows);
  XLSX.utils.book_append_sheet(wb, ws, mode === 'BAYANGAN' ? 'Rapor_Bayangan' : 'Rapor_Akhir');
  XLSX.writeFile(wb, `Daftar_Nilai_${mode === 'BAYANGAN' ? 'Rapor_Bayangan_PTS' : 'Akhir_Semester_PAS'}.xlsx`);
};

const raporDescriptions = ref({});

const syncRaporDescriptions = () => {
  const map = {};
  (props.endSemesterData?.students || []).forEach(s => {
    const saved = props.reportCards?.[s.id_siswa]?.deskripsi_capaian;
    map[s.id_siswa] = saved || s.deskripsi_capaian_draft || 'Menunjukkan perkembangan capaian pembelajaran yang positif.';
  });
  raporDescriptions.value = map;
};

watch(() => [props.endSemesterData, props.reportCards], syncRaporDescriptions, { immediate: true, deep: true });

const currentReportApprovalStatus = computed(() => {
  const cards = Object.values(props.reportCards || {});
  if (!cards.length) return 'BELUM DISIMPAN';
  return cards[0]?.status_approval || 'DRAFT';
});

const raporForm = useForm({
  id_kelas: '',
  id_mapel: '',
  submit_action: 'DRAFT',
  records: [],
});

const saveRaporSubmission = (action) => {
  raporForm.id_kelas = props.selectedKelas;
  raporForm.id_mapel = props.selectedMapel;
  raporForm.submit_action = action;
  raporForm.records = (props.endSemesterData?.students || []).map(s => ({
    id_siswa: s.id_siswa,
    deskripsi_capaian: raporDescriptions.value[s.id_siswa] || '-',
  }));
  raporForm.post('/guru/nilai-akhir/rapor', { preserveScroll: true });
};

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
      { href: '/guru/nilai-akhir', icon: '📋', label: 'Kelola Nilai' },
      { href: '/guru/rapor-preview', icon: '📑', label: 'Rapor Preview' },
    ],
  },
];

const urlTab = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('tab') : null;
const activeTab = ref(urlTab === 'akhir' || urlTab === 'preview' ? 'akhir' : 'formatif');
const activeSubPhase = ref('mid');

// Form Filter
const filterForm = useForm({
  id_kelas: props.selectedKelas,
  id_mapel: props.selectedMapel,
});

const filteredKelasList = computed(() => {
  const mapelKey = String(filterForm.id_mapel || '');
  const mapped = props.allocationsByMapel?.[mapelKey];
  if (Array.isArray(mapped) && mapped.length > 0) {
    return mapped;
  }
  return props.kelasList || [];
});

watch(
  () => [props.selectedKelas, props.selectedMapel],
  ([newKelas, newMapel]) => {
    filterForm.id_kelas = newKelas;
    filterForm.id_mapel = newMapel;
    raporForm.id_kelas = newKelas;
    raporForm.id_mapel = newMapel;
  }
);

const onMapelFilterChange = () => {
  const validClasses = filteredKelasList.value;
  const currentStillValid = validClasses.some((c) => Number(c.id_kelas) === Number(filterForm.id_kelas));
  const nextKelas = currentStillValid
    ? filterForm.id_kelas
    : (validClasses[0]?.id_kelas || '');
  filterForm.id_kelas = nextKelas;

  router.get('/guru/nilai-akhir', {
    id_mapel: filterForm.id_mapel,
    id_kelas: nextKelas,
  }, { preserveState: true });
};

const onKelasFilterChange = () => {
  if (!filterForm.id_kelas) return;
  router.get('/guru/nilai-akhir', {
    id_kelas: filterForm.id_kelas,
    id_mapel: filterForm.id_mapel,
  }, { preserveState: true });
};

const downloadNilaiExcel = () => {
  const midStudents = props.midSemesterData?.students || [];
  const endStudents = props.endSemesterData?.students || [];

  if (!midStudents.length && !endStudents.length) {
    window.dispatchEvent(new CustomEvent('toast', {
      detail: { message: 'Belum ada data nilai siswa untuk diunduh.', type: 'error' },
    }));
    return;
  }

  const mapelName = (props.mapelList || []).find(m => m.id_mapel == props.selectedMapel)?.nama_mapel || 'Mapel';
  const kelasName = (props.kelasList || []).find(k => k.id_kelas == props.selectedKelas)?.nama_kelas || 'Kelas';
  const safeMapel = mapelName.replace(/[^\w\-]+/g, '_');
  const safeKelas = kelasName.replace(/[^\w\-]+/g, '_');
  const kkmVal = Number(props.kkm || 75);

  const wb = XLSX.utils.book_new();

  const endRows = endStudents.map((s, idx) => ({
    'No': idx + 1,
    'NIS': s.nis || '-',
    'Nama Siswa': s.nama || '-',
    'Rata Sumatif TP': s.rata_tp ?? '-',
    'Kelengkapan TP': s.label_kelengkapan || '-',
    'SAS': s.sas ?? '-',
    'Nilai Rapor Akhir': s.nilai_rapor ?? '-',
    'Status KKM': s.nilai_rapor === null || s.nilai_rapor === undefined
      ? 'Belum Dinilai'
      : (Number(s.nilai_rapor) >= kkmVal ? 'Tuntas' : 'Belum Tuntas'),
    'Deskripsi Capaian Kompetensi': raporDescriptions.value[s.id_siswa] || '-',
  }));
  const wsEnd = XLSX.utils.json_to_sheet(endRows.length ? endRows : [{ Info: 'Belum ada data akhir semester' }]);
  XLSX.utils.book_append_sheet(wb, wsEnd, 'Rekap_Akhir_Semester');

  const midRows = midStudents.map((s, idx) => ({
    'No': idx + 1,
    'NIS': s.nis || '-',
    'Nama Siswa': s.nama || '-',
    'Kehadiran (%)': s.absensi ?? '-',
    'Formatif (Info 0%)': s.formatif ?? '-',
    'Rata Sumatif TP': s.rata_tp ?? '-',
    'Kelengkapan TP': s.label_kelengkapan || '-',
    'STS': s.sts ?? '-',
    'Nilai Rapor STS': s.nilai_rapor ?? '-',
  }));
  const wsMid = XLSX.utils.json_to_sheet(midRows.length ? midRows : [{ Info: 'Belum ada data tengah semester' }]);
  XLSX.utils.book_append_sheet(wb, wsMid, 'Rekap_Tengah_Semester');

  const asmRows = (props.assessments || []).map((a, idx) => ({
    'No': idx + 1,
    'Nama Asesmen': a.nama_asesmen || '-',
    'Kategori': a.kategori || '-',
    'Bentuk': a.bentuk_asesmen || '-',
    'Tanggal': a.tanggal || '-',
    'Jumlah TP': (a.learning_objectives || []).length,
  }));
  const wsAsm = XLSX.utils.json_to_sheet(asmRows.length ? asmRows : [{ Info: 'Belum ada asesmen' }]);
  XLSX.utils.book_append_sheet(wb, wsAsm, 'Daftar_Asesmen');

  XLSX.writeFile(wb, `Nilai_${safeMapel}_${safeKelas}.xlsx`);
  window.dispatchEvent(new CustomEvent('toast', {
    detail: { message: `Nilai ${mapelName} (${kelasName}) berhasil diunduh.`, type: 'success' },
  }));
};

// Form Asesmen Formatif (Tambah/Edit)
const showAssessmentModal = ref(false);
const asmForm = useForm({
  id_assessment: null,
  id_bab: '',
  id_kelas: props.selectedKelas,
  id_mapel: props.selectedMapel,
  nama_asesmen: '',
  kategori: 'FORMATIF',
  bentuk_asesmen: 'Tugas',
  tanggal: new Date().toISOString().substr(0, 10),
  deskripsi: '',
  status: 'DRAFT',
  tp_ids: [],
});

const openCreateAssessmentModal = () => {
  asmForm.reset();
  asmForm.id_kelas = props.selectedKelas;
  asmForm.id_mapel = props.selectedMapel;
  asmForm.tp_ids = [];
  if (props.babs && props.babs.length > 0) {
    asmForm.id_bab = props.babs[0].id_bab;
  }
  showAssessmentModal.value = true;
};

const submitAssessmentForm = () => {
  if (asmForm.tp_ids.length === 0) {
    window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Pilih minimal satu Tujuan Pembelajaran (TP) yang diukur!', type: 'error' } }));
    return;
  }
  asmForm.post('/guru/asesmen/store', {
    preserveScroll: true,
    onSuccess: () => {
      showAssessmentModal.value = false;
    }
  });
};

const deleteAssessment = (id) => {
  if (confirm('Apakah Anda yakin ingin menghapus asesmen formatif ini?')) {
    router.delete(`/guru/asesmen/${id}`, {
      preserveScroll: true
    });
  }
};

// Form Input Skor (Siswa)
const showScorePanel = ref(false);
const activeAsm = ref(null);
const scoreForm = useForm({
  id_assessment: null,
  students: []
});

const openInputScorePanel = (asm) => {
  activeAsm.value = asm;
  scoreForm.id_assessment = asm.id_assessment;
  
  // Map student list from props.midSemesterData
  const baseStudents = props.midSemesterData?.students || [];
  scoreForm.students = baseStudents.map(s => {
    // Find if score already exists for this assessment
    const existScore = (asm.scores || []).find(sc => sc.id_siswa === s.id_siswa);
    return {
      id_siswa: s.id_siswa,
      nama: s.nama,
      nis: s.nis,
      nilai: existScore ? Math.round(existScore.nilai) : '',
      catatan: existScore ? existScore.catatan : ''
    };
  });

  showScorePanel.value = true;
};

const submitScoreForm = () => {
  scoreForm.post('/guru/asesmen/input-nilai', {
    preserveScroll: true,
    onSuccess: () => {
      showScorePanel.value = false;
    }
  });
};

// Form STS Input
const stsForm = useForm({
  id_kelas: props.selectedKelas,
  id_mapel: props.selectedMapel,
  tipe: 'STS',
  students: []
});

// Form SAS Input
const sasForm = useForm({
  id_kelas: props.selectedKelas,
  id_mapel: props.selectedMapel,
  tipe: 'SAS',
  students: []
});

// Sync STS & SAS Forms when props change
const syncSumativeForms = () => {
  stsForm.id_kelas = props.selectedKelas;
  stsForm.id_mapel = props.selectedMapel;
  
  const baseStudents = props.midSemesterData?.students || [];
  stsForm.students = baseStudents.map(s => ({
    id_siswa: s.id_siswa,
    nama: s.nama,
    nis: s.nis,
    nilai: s.sts !== null ? Math.round(s.sts) : '',
  }));

  sasForm.id_kelas = props.selectedKelas;
  sasForm.id_mapel = props.selectedMapel;
  const sasStudents = props.endSemesterData?.students || [];
  sasForm.students = sasStudents.map(s => ({
    id_siswa: s.id_siswa,
    nama: s.nama,
    nis: s.nis,
    nilai: s.sas !== null ? Math.round(s.sas) : '',
  }));
};

onMounted(() => {
  syncSumativeForms();
});

watch(() => props.midSemesterData, () => {
  syncSumativeForms();
}, { deep: true });

const saveStsScores = () => {
  stsForm.post('/guru/nilai-akhir', {
    preserveScroll: true,
  });
};

const saveSasScores = () => {
  sasForm.post('/guru/nilai-akhir', {
    preserveScroll: true,
  });
};

// Computations & Utilities
const formatifAssessments = computed(() => {
  return (props.assessments || []).filter(a => a.kategori === 'FORMATIF');
});

const getTabLabel = (tab) => {
  if (tab === 'formatif') return 'Nilai Formatif';
  if (tab === 'sts') return 'Nilai STS';
  if (tab === 'sas') return 'Nilai SAS';
  return 'Nilai Akhir & Pratinjau Rapor';
};
</script>

<style scoped>
input[type="number"]::-webkit-inner-spin-button,
input[type="number"]::-webkit-outer-spin-button {
  -webkit-appearance: none;
  margin: 0;
}
input[type="number"] {
  -moz-appearance: textfield;
}
</style>
