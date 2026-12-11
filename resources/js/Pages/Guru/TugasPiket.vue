<template>
  <Head title="Tugas Piket" />

  <AppLayout
    title="Laporan Kehadiran Guru"
    :subtitle="`Shift ${shift} — ${hariIni}`"
    :navigation="navigation"
  >
    <template #topbar-actions>
      <button @click="generateLaporanWa" class="flex items-center gap-2 px-4 py-2 rounded-lg bg-green-500 hover:bg-green-400 text-white text-sm font-bold transition-all shadow-[0_0_15px_rgba(34,197,94,0.3)] hover:scale-105">
        <span class="text-lg">💬</span> Share Laporan ke WA
      </button>
    </template>

    <!-- ALERT NOTIFIKASI ANOMALI BOLOS SESI HARI INI -->
    <div
      v-if="anomaliesToday && anomaliesToday.length > 0"
      class="mb-6 rounded-2xl border border-rose-500/40 bg-rose-500/10 p-4 space-y-2"
    >
      <div class="text-xs font-black uppercase tracking-wider text-rose-300">
        🚨 Notifikasi Siswa Alfa di Sesi Pelajaran Hari Ini ({{ anomaliesToday.length }})
      </div>
      <div
        v-for="anom in anomaliesToday"
        :key="anom.id"
        class="p-2.5 rounded-xl bg-black/30 border border-rose-500/20 text-xs text-slate-800 flex flex-wrap items-center justify-between gap-2"
      >
        <div>
          <strong class="text-slate-900">{{ anom.nama_siswa }}</strong> ({{ anom.kelas }}) —
          <span class="text-rose-200">{{ anom.deskripsi }}</span>
        </div>
        <span class="text-[10px] font-mono text-slate-600">{{ anom.mapel }} • {{ anom.guru }}</span>
      </div>
    </div>

    <!-- TABS -->
    <div class="flex gap-4 mb-6 border-b border-slate-200 pb-2">
      <button 
        @click="activeTab = 'GURU'" 
        class="px-4 py-2 font-bold transition-colors"
        :class="activeTab === 'GURU' ? 'text-indigo-400 border-b-2 border-indigo-400' : 'text-slate-600 hover:text-slate-900'">
        1. Kehadiran Guru
      </button>
      <button 
        @click="activeTab = 'SISWA'" 
        class="px-4 py-2 font-bold transition-colors"
        :class="activeTab === 'SISWA' ? 'text-indigo-400 border-b-2 border-indigo-400' : 'text-slate-600 hover:text-slate-900'">
        2. Keterlambatan Siswa
      </button>
      <button 
        @click="activeTab = 'KELAS'" 
        class="px-4 py-2 font-bold transition-colors"
        :class="activeTab === 'KELAS' ? 'text-indigo-400 border-b-2 border-indigo-400' : 'text-slate-600 hover:text-slate-900'">
        3. Keliling Kelas
      </button>
    </div>

    <!-- TAB 1: KEHADIRAN GURU -->
    <div v-show="activeTab === 'GURU'" class="bg-[#ffffff] border border-slate-200 rounded-2xl overflow-hidden shadow-2xl animate-fade-in">
      <div class="p-5 border-b border-slate-200 flex items-center justify-between">
        <div>
          <h3 class="text-lg font-black text-slate-900">Daftar Guru Terjadwal Shift {{ shift }}</h3>
          <p class="text-xs text-slate-600">Silakan ceklis atau pilih status kehadiran guru secara real-time.</p>
        </div>
        <div class="flex items-center gap-3">
           <div class="px-3 py-1 bg-slate-100 border border-slate-200 rounded-lg text-xs font-semibold text-slate-700">
             Total: {{ teachers.length }} Guru
           </div>
        </div>
      </div>
      
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
          <thead>
            <tr class="bg-slate-100 border-b border-slate-200">
              <th class="px-6 py-4 text-xs font-semibold text-slate-700 uppercase tracking-wider w-10">No</th>
              <th class="px-6 py-4 text-xs font-semibold text-slate-700 uppercase tracking-wider">Hadir?</th>
              <th class="px-6 py-4 text-xs font-semibold text-slate-700 uppercase tracking-wider">Nama Guru</th>
              <th class="px-6 py-4 text-xs font-semibold text-slate-700 uppercase tracking-wider">
                {{ operationMode === 'SIMPLE' ? 'Sesi Dibuka Hari Ini' : 'Jadwal Pertama' }}
              </th>
              <th class="px-6 py-4 text-xs font-semibold text-slate-700 uppercase tracking-wider">Status Kehadiran Harian</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-200">
            <tr v-for="(guru, index) in teachers" :key="guru.id_guru" 
                class="transition-colors"
                :class="guru.status === 'HADIR' ? 'bg-green-900/10' : 'hover:bg-slate-100'">
              <td class="px-6 py-4 text-slate-600 text-sm font-mono">{{ index + 1 }}</td>
              
              <!-- Ceklis Cepat Hadir -->
              <td class="px-6 py-4">
                <button 
                  @click="toggleHadir(guru)"
                  class="w-8 h-8 rounded-lg flex items-center justify-center transition-all border shadow-sm"
                  :class="guru.status === 'HADIR' ? 'bg-green-500 border-green-400 text-white' : 'bg-slate-100 border-slate-200 text-transparent hover:bg-slate-100'"
                >
                  <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd" />
                  </svg>
                </button>
              </td>
              
              <td class="px-6 py-4">
                <div class="font-bold text-slate-900">{{ guru.nama_guru }}</div>
              </td>
              
              <td class="px-6 py-4">
                <div v-if="operationMode === 'SIMPLE'" class="text-xs font-bold" :class="guru.sesi_dibuka > 0 ? 'text-emerald-400' : 'text-slate-500'">
                  {{ guru.sesi_dibuka > 0 ? `${guru.sesi_dibuka} Sesi Aktif/Selesai` : 'Belum buka sesi' }}
                </div>
                <div v-else class="text-sm font-semibold text-indigo-400">Jam ke-{{ guru.jam_ke }}</div>
              </td>
              
              <!-- Opsi Status Lainnya -->
              <td class="px-6 py-4">
                <div class="flex items-center gap-2">
                  <select 
                    v-model="guru.status" 
                    @change="updateStatus(guru)"
                    class="bg-slate-100 border border-slate-200 text-slate-900 rounded-lg px-2 py-1.5 text-xs focus:outline-none focus:border-indigo-500 min-w-[115px]">
                    <option :value="null">-- Belum Ada --</option>
                    <option value="HADIR">HADIR</option>
                    <option value="TERLAMBAT">TERLAMBAT</option>
                    <option value="SAKIT">SAKIT</option>
                    <option value="IZIN">IZIN</option>
                    <option value="ALPA">ALFA HARIAN</option>
                    <option value="LAINNYA">Dinas / Lainnya</option>
                  </select>

                  <input 
                    v-if="guru.status !== 'HADIR'"
                    v-model="guru.keterangan_jam"
                    @blur="updateStatus(guru)"
                    placeholder="Contoh: Mulai Jam ke-2"
                    class="bg-slate-100 border border-slate-200 text-slate-900 rounded-lg px-2 py-1.5 text-xs w-40 focus:outline-none focus:border-indigo-500"
                  />
                </div>
              </td>
            </tr>
            <tr v-if="teachers.length === 0">
              <td colspan="5" class="px-6 py-12 text-center text-slate-600">
                <div class="text-4xl mb-3">😴</div>
                Tidak ada jadwal guru di shift ini.
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- TAB 2: SISWA TERLAMBAT -->
    <div v-show="activeTab === 'SISWA'" class="animate-fade-in space-y-6">
      <!-- Form Input -->
      <div class="bg-[#ffffff] border border-slate-200 rounded-2xl p-6 shadow-2xl">
        
        <!-- Header & Segment Control / Scan Button -->
        <div class="flex items-center justify-between mb-5 flex-wrap gap-4 border-b border-slate-200 pb-4">
          <div>
            <h3 class="text-base font-bold text-slate-900">Catat Siswa Terlambat</h3>
            <p class="text-xs text-slate-600">Pilih salah satu metode pencarian/pemilihan di bawah ini.</p>
          </div>
          
          <div class="flex items-center gap-3 flex-wrap sm:flex-nowrap">
            <!-- Segment Control -->
            <div class="flex bg-slate-100 p-1 rounded-xl border border-slate-200 flex-shrink-0">
              <button 
                type="button"
                @click="piketPickMode = 'SEARCH'"
                class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all cursor-pointer"
                :class="piketPickMode === 'SEARCH' ? 'bg-indigo-600 text-white shadow-md' : 'text-slate-600 hover:text-slate-900'"
              >
                🔍 Cari Nama/NIS
              </button>
              <button 
                @click="piketPickMode = 'CLASS'"
                type="button"
                class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all cursor-pointer"
                :class="piketPickMode === 'CLASS' ? 'bg-indigo-600 text-white shadow-md' : 'text-slate-600 hover:text-slate-900'"
              >
                🏫 Pilih per Kelas
              </button>
            </div>
            
            <!-- Scan QR Button -->
            <button 
              @click="openQrScanner"
              type="button"
              class="flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-xs font-bold text-white shadow-lg transition-all hover:scale-105 cursor-pointer border border-emerald-500/20"
            >
              <span>📷</span> Scan QR Siswa
            </button>
          </div>
        </div>

        <form @submit.prevent="submitSiswaTelat" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
          <!-- Opsi 1: Search Autocomplete -->
          <div v-if="piketPickMode === 'SEARCH'" class="col-span-1 md:col-span-1 relative">
            <label class="block text-xs font-bold text-slate-600 mb-1">Cari Siswa</label>
            <input 
              v-model="searchQuery" 
              @focus="showDropdown = true"
              placeholder="Ketik Nama / NIS..."
              class="w-full bg-black/20 border border-slate-200 rounded-lg px-3 py-2 text-slate-900 focus:border-indigo-500 outline-none text-sm h-[38px]"
            />
            <!-- Dropdown -->
            <div v-if="showDropdown && filteredStudents.length > 0" class="absolute z-50 mt-1 w-[300px] max-h-60 overflow-y-auto bg-[#ffffff] border border-slate-200 rounded-lg shadow-xl">
              <div 
                v-for="s in filteredStudents" 
                :key="s.id" 
                @click="selectStudent(s)"
                class="px-3 py-2 hover:bg-indigo-500/20 cursor-pointer border-b border-slate-200 transition-colors"
              >
                <div class="text-sm font-bold text-slate-900">{{ s.nama }} <span class="text-xs text-slate-600 font-normal">({{ s.kelas }})</span></div>
                <div class="text-[11px] text-indigo-300 font-mono">NIS: {{ s.nis }}</div>
              </div>
            </div>
          </div>
          
          <!-- Opsi 2: Class Picker Dropdown -->
          <div v-if="piketPickMode === 'CLASS'" class="col-span-1 md:col-span-1">
            <label class="block text-xs font-bold text-slate-600 mb-1">Pilih Kelas</label>
            <select 
              v-model="selectedClassForTelat"
              class="w-full bg-black/20 border border-slate-200 rounded-lg px-3 py-2 text-slate-900 focus:border-indigo-500 outline-none text-sm h-[38px]"
            >
              <option :value="null">-- Pilih Kelas --</option>
              <option v-for="c in classes" :key="c.id" :value="c.nama_kelas">{{ c.nama_kelas }}</option>
            </select>
          </div>

          <!-- Terpilih Display -->
          <div class="col-span-1 md:col-span-1">
            <label class="block text-xs font-bold text-slate-600 mb-1">Terpilih</label>
            <div class="w-full bg-indigo-500/10 border border-indigo-500/20 rounded-lg px-3 py-2 text-indigo-200 text-sm h-[38px] flex items-center overflow-hidden whitespace-nowrap">
              {{ formTelat.nama_siswa || 'Belum memilih...' }}
            </div>
          </div>

          <!-- Alasan/Keterangan -->
          <div class="col-span-1 md:col-span-1">
            <label class="block text-xs font-bold text-slate-600 mb-1">Alasan / Keterangan</label>
            <input 
              v-model="formTelat.alasan" 
              placeholder="Contoh: Bangun kesiangan"
              class="w-full bg-black/20 border border-slate-200 rounded-lg px-3 py-2 text-slate-900 focus:border-indigo-500 outline-none text-sm h-[38px]"
            />
          </div>

          <!-- Tindakan & Submit -->
          <div class="col-span-1 md:col-span-1 flex gap-2">
            <div class="flex-1">
              <label class="block text-xs font-bold text-slate-600 mb-1">Tindakan</label>
              <input 
                v-model="formTelat.tindakan" 
                required
                placeholder="Contoh: Pungut sampah"
                class="w-full bg-black/20 border border-slate-200 rounded-lg px-3 py-2 text-slate-900 focus:border-indigo-500 outline-none text-sm h-[38px]"
              />
            </div>
            <button 
              type="submit" 
              :disabled="!formTelat.id_siswa || formTelat.processing"
              class="h-[38px] px-4 rounded-lg font-bold text-sm bg-indigo-600 hover:bg-indigo-500 text-white disabled:opacity-50 transition-colors shadow-lg cursor-pointer"
            >
              Catat!
            </button>
          </div>

          <!-- List nama siswa ketika pick mode 'CLASS' dan kelas sudah dipilih -->
          <div v-if="piketPickMode === 'CLASS' && selectedClassForTelat" class="col-span-1 md:col-span-4 mt-2">
            <label class="block text-xs font-bold text-slate-600 mb-1.5">Klik Nama Siswa yang Terlambat:</label>
            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-2 max-h-48 overflow-y-auto bg-black/25 p-3 rounded-xl border border-slate-200">
              <button
                v-for="s in studentsInSelectedClass"
                :key="s.id"
                type="button"
                @click="selectStudent(s)"
                class="px-3 py-2 text-xs font-semibold rounded-lg border text-left transition-all truncate cursor-pointer"
                :class="formTelat.id_siswa === s.id 
                  ? 'bg-indigo-600 border-indigo-500 text-white shadow-md shadow-indigo-600/25' 
                  : 'bg-slate-100 border-slate-200 text-slate-700 hover:bg-slate-100 hover:text-slate-900'"
              >
                {{ s.nama }}
              </button>
            </div>
          </div>
        </form>
      </div>

      <!-- Tabel Riwayat Hari Ini -->
      <div class="bg-[#ffffff] border border-slate-200 rounded-2xl overflow-hidden shadow-2xl">
        <div class="p-5 border-b border-slate-200">
          <h3 class="text-lg font-black text-slate-900">Riwayat Terlambat Hari Ini</h3>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-left text-sm border-collapse">
            <thead>
              <tr class="bg-slate-100 border-b border-slate-200 text-slate-600 uppercase tracking-wider text-xs">
                <th class="px-6 py-3 font-semibold">Waktu</th>
                <th class="px-6 py-3 font-semibold">Nama Siswa</th>
                <th class="px-6 py-3 font-semibold">Kelas</th>
                <th class="px-6 py-3 font-semibold">Alasan</th>
                <th class="px-6 py-3 font-semibold">Tindakan</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
              <tr v-for="late in lateStudentsToday" :key="late.id" class="hover:bg-slate-100 transition-colors">
                <td class="px-6 py-3 text-indigo-400 font-mono">{{ late.waktu }}</td>
                <td class="px-6 py-3 text-slate-900 font-bold">{{ late.nama }}</td>
                <td class="px-6 py-3 text-slate-700">{{ late.kelas }}</td>
                <td class="px-6 py-3 text-slate-700">{{ late.keterangan || '-' }}</td>
                <td class="px-6 py-3 text-rose-400">{{ late.tipe_tindakan }}</td>
              </tr>
              <tr v-if="lateStudentsToday.length === 0">
                <td colspan="5" class="px-6 py-8 text-center text-slate-600">Belum ada siswa yang dicatat terlambat hari ini. Bagus!</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- TAB 3: KELILING KELAS (REKAP ABSENSI HARIAN) -->
    <div v-show="activeTab === 'KELAS'" class="animate-fade-in space-y-6">
      <div class="bg-[#ffffff] border border-slate-200 rounded-2xl p-6 shadow-2xl">
        <div class="flex items-center justify-between mb-6 border-b border-slate-200 pb-4">
          <div>
            <h3 class="text-lg font-black text-slate-900">Buku Piket: Keliling Kelas</h3>
            <p class="text-xs text-slate-600">Pilih kelas, dan tandai siswa yang TIDAK HADIR hari ini.</p>
          </div>
          <div class="w-64">
            <label class="block text-xs font-bold text-slate-600 mb-1">Pilih Kelas</label>
            <select 
              v-model="selectedClassId" 
              @change="loadClassStudents"
              class="w-full bg-black/20 border border-slate-200 rounded-lg px-3 py-2 text-slate-900 focus:border-indigo-500 outline-none text-sm">
              <option :value="null">-- Pilih Kelas --</option>
              <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.nama_kelas }}</option>
            </select>
          </div>
        </div>

        <div v-if="selectedClassId && classStudents.length > 0">
          <div class="flex justify-between items-center mb-3">
            <div class="text-sm text-indigo-300 font-bold">
              Total Siswa: {{ classStudents.length }}
            </div>
            <button 
              @click="submitAbsensiKelas"
              :disabled="isSubmittingAbsen"
              class="px-4 py-2 rounded-lg font-bold text-sm bg-indigo-600 hover:bg-indigo-500 text-white disabled:opacity-50 transition-colors shadow-lg"
            >
              {{ isSubmittingAbsen ? 'Menyimpan...' : 'Simpan Rekap Kelas Ini' }}
            </button>
          </div>
          
          <div class="overflow-x-auto">
            <table class="w-full text-left text-sm border-collapse">
              <thead>
                <tr class="bg-slate-100 border-b border-slate-200 text-slate-600 uppercase tracking-wider text-xs">
                  <th class="px-4 py-3 font-semibold w-10">No</th>
                  <th class="px-4 py-3 font-semibold">Nama Siswa</th>
                  <th class="px-4 py-3 font-semibold w-40">Status Harian</th>
                  <th class="px-4 py-3 font-semibold">Keterangan Tambahan</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-200">
                <tr v-for="(s, index) in classStudents" :key="s.id_siswa" class="hover:bg-slate-100 transition-colors">
                  <td class="px-4 py-3 text-slate-600 font-mono">{{ index + 1 }}</td>
                  <td class="px-4 py-3 text-slate-900 font-bold">{{ s.nama_siswa }}</td>
                  <td class="px-4 py-3">
                    <select 
                      v-model="s.status"
                      class="bg-black/20 border border-slate-200 text-slate-900 rounded-lg px-2 py-1.5 text-xs focus:outline-none focus:border-indigo-500 w-full"
                      :class="{'text-emerald-400': s.status === 'HADIR', 'text-yellow-400': s.status === 'SAKIT', 'text-blue-400': s.status === 'IZIN', 'text-red-400': s.status === 'ALPA'}"
                    >
                      <option value="HADIR" class="text-emerald-400">✅ HADIR</option>
                      <option value="SAKIT" class="text-yellow-400">Sakit</option>
                      <option value="IZIN" class="text-blue-400">Izin</option>
                      <option value="ALPA" class="text-red-400">Alfa</option>
                    </select>
                  </td>
                  <td class="px-4 py-3">
                    <input 
                      v-if="s.status !== 'HADIR'"
                      v-model="s.keterangan" 
                      placeholder="Surat dokter / Izin ortu..."
                      class="w-full bg-black/20 border border-slate-200 rounded-lg px-2 py-1 text-slate-900 focus:border-indigo-500 outline-none text-xs"
                    />
                    <span v-else class="text-xs text-slate-500 italic">-</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div v-else-if="selectedClassId" class="py-10 text-center text-slate-600">
          Tidak ada data siswa di kelas ini.
        </div>
      </div>
    </div>

    <!-- Modal QR Scanner -->
    <div v-if="showQrScannerModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
      <div class="fixed inset-0 bg-black/80 backdrop-blur-sm" @click="showQrScannerModal = false"></div>
      
      <div class="relative w-full max-w-md rounded-2xl border border-slate-200 shadow-2xl p-6 overflow-hidden flex flex-col items-center text-center z-10" style="background: var(--card)">
        <div class="flex items-center justify-between w-full border-b border-slate-200 pb-3 mb-4">
          <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
            <span>📷</span> Scan QR Kartu Pelajar
          </h3>
          <button @click="showQrScannerModal = false" type="button" class="text-slate-600 hover:text-slate-900 transition-colors text-lg font-bold">
            ✕
          </button>
        </div>

        <!-- Scanner Box -->
        <div class="w-full aspect-square rounded-2xl overflow-hidden border-4 border-indigo-500/30 relative bg-black mb-4">
          <qrcode-stream 
            v-if="showQrScannerModal && !isQrLoading"
            @detect="onQrDetect" 
            @camera-on="onQrCameraOn"
            @error="onQrError"
            style="position:absolute;inset:0;width:100%;height:100%;"
          ></qrcode-stream>

          <div v-if="isQrLoading" class="absolute inset-0 bg-black/75 flex flex-col items-center justify-center">
            <span class="w-8 h-8 border-4 border-indigo-400 border-t-transparent rounded-full animate-spin mb-3"></span>
            <span class="text-indigo-400 text-xs font-bold animate-pulse">Menyiapkan Kamera...</span>
          </div>
        </div>

        <div v-if="qrError" class="text-xs text-red-400 font-semibold bg-red-500/10 p-2.5 rounded-xl border border-red-500/20 w-full mb-2">
          {{ qrError }}
        </div>
        
        <p class="text-[10px] text-slate-500">Arahkan kamera ke QR Code Kartu Pelajar Digital pada dashboard siswa.</p>
      </div>
    </div>

  </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue';
import { Head, router, usePage, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { QrcodeStream } from 'vue-qrcode-reader';

const props = defineProps({
  shift: String,
  operationMode: String,
  hariIni: String,
  teachers: Array,
  anomaliesToday: {
    type: Array,
    default: () => []
  },
  students: {
    type: Array,
    default: () => []
  },
  lateStudentsToday: {
    type: Array,
    default: () => []
  },
  classes: {
    type: Array,
    default: () => []
  }
});

const page = usePage();
const activeTab = ref('GURU'); // 'GURU', 'SISWA', 'KELAS'

// Pick modes
const piketPickMode = ref('SEARCH'); // 'SEARCH', 'CLASS'
const selectedClassForTelat = ref(null);

const studentsInSelectedClass = computed(() => {
  if (!selectedClassForTelat.value) return [];
  return props.students.filter(s => s.kelas === selectedClassForTelat.value);
});

// Fitur Pencarian Siswa
const searchQuery = ref('');
const showDropdown = ref(false);

const filteredStudents = computed(() => {
  if (!searchQuery.value) return [];
  const query = searchQuery.value.toLowerCase();
  return props.students.filter(s => 
    s.nama.toLowerCase().includes(query) || 
    s.nis.toLowerCase().includes(query)
  ).slice(0, 5); // Batasi 5 hasil agar tidak berat
});

// Fitur QR Code Scanner
const showQrScannerModal = ref(false);
const isQrLoading = ref(false);
const qrError = ref('');

const openQrScanner = () => {
  showQrScannerModal.value = true;
  isQrLoading.value = true;
  qrError.value = '';
};

const onQrCameraOn = () => {
  isQrLoading.value = false;
};

const onQrDetect = (detectedCodes) => {
  if (detectedCodes.length === 0) return;
  const rawValue = detectedCodes[0].rawValue;
  
  // Find student by NIS
  const matchedStudent = props.students.find(s => s.nis === rawValue);
  
  if (matchedStudent) {
    selectStudent(matchedStudent);
    showQrScannerModal.value = false;
    window.dispatchEvent(new CustomEvent('toast', { detail: { message: `Siswa terdeteksi: ${matchedStudent.nama}!`, type: 'success' } }));
  } else {
    qrError.value = `Siswa dengan NIS "${rawValue}" tidak ditemukan.`;
  }
};

const onQrError = (error) => {
  isQrLoading.value = false;
  qrError.value = 'ERROR: Kamera tidak dapat diakses. Pastikan browser mengizinkan kamera atau akses via HTTPS.';
  if (error.name === 'NotAllowedError') {
    qrError.value = 'Akses kamera ditolak oleh pengguna.';
  } else if (error.name === 'NotFoundError') {
    qrError.value = 'Tidak ada perangkat kamera ditemukan.';
  } else {
    qrError.value = 'Gagal mengakses kamera: ' + error.message;
  }
};

const formTelat = useForm({
  id_siswa: null,
  nama_siswa: '',
  alasan: '',
  tindakan: '',
});

const selectStudent = (student) => {
  formTelat.id_siswa = student.id;
  formTelat.nama_siswa = student.nama + ' (' + student.kelas + ')';
  searchQuery.value = '';
  showDropdown.value = false;
};

const submitSiswaTelat = () => {
  formTelat.post('/guru/tugas-piket/siswa-telat', {
    preserveScroll: true,
    onSuccess: () => {
      formTelat.reset();
      window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Siswa terlambat berhasil dicatat!', type: 'success' } }));
    }
  });
};

// Fitur Keliling Kelas
const selectedClassId = ref(null);
const classStudents = ref([]);
const isSubmittingAbsen = ref(false);

const loadClassStudents = () => {
  if (!selectedClassId.value) {
    classStudents.value = [];
    return;
  }
  
  const className = props.classes.find(c => c.id === selectedClassId.value)?.nama_kelas;
  
  // Ambil siswa yang kelasnya sama, siapkan reaktif object
  classStudents.value = props.students
    .filter(s => s.kelas === className)
    .map(s => ({
      id_siswa: s.id,
      nama_siswa: s.nama,
      status: 'HADIR', // Default
      keterangan: ''
    }));
};

const submitAbsensiKelas = () => {
  if (classStudents.value.length === 0) return;
  isSubmittingAbsen.value = true;
  
  // Hanya kirim yang absen
  const absenData = classStudents.value
    .filter(s => s.status !== 'HADIR')
    .map(s => ({
      id_siswa: s.id_siswa,
      status: s.status,
      keterangan: s.keterangan
    }));

  router.post('/guru/tugas-piket/absensi-kelas', {
    id_kelas: selectedClassId.value,
    absensi: absenData
  }, {
    preserveScroll: true,
    onSuccess: () => {
      isSubmittingAbsen.value = false;
      window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Absensi harian kelas berhasil direkap!', type: 'success' } }));
    },
    onError: () => {
      isSubmittingAbsen.value = false;
      window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Gagal merekap absensi!', type: 'error' } }));
    }
  });
};

const toggleHadir = (guru) => {
  if (guru.status === 'HADIR') {
    guru.status = null;
    guru.keterangan_jam = null;
  } else {
    guru.status = 'HADIR';
    guru.keterangan_jam = null;
  }
  updateStatus(guru);
};

const updateStatus = (guru) => {
  router.post('/guru/tugas-piket/absensi', {
    id_guru: guru.id_guru,
    status: guru.status || 'LAINNYA',
    keterangan_jam: guru.keterangan_jam,
  }, {
    preserveScroll: true,
  });
};

const generateLaporanWa = () => {
  let text = `*Laporan Kehadiran Guru*\n*Tanggal:* ${props.hariIni}\n*Shift:* ${props.shift}\n\n`;
  
  props.teachers.forEach((guru, index) => {
    let checkmark = guru.status === 'HADIR' ? '✅' : '  ';
    let line = `${index + 1}. [${checkmark}] ${guru.nama_guru} (Jam ke-${guru.jam_ke})`;
    
    if (guru.status === 'SAKIT') line += ` - *Sakit*`;
    else if (guru.status === 'IZIN') line += ` - *Izin*`;
    else if (guru.status === 'LAINNYA' && guru.keterangan_jam) line += ` - *${guru.keterangan_jam}*`;
    
    text += line + '\n';
  });
  
  text += `\n*Petugas Piket:* ${/* Nama guru piket here */ 'Sistem Piket'}`;

  const encodedText = encodeURIComponent(text);
  // URL Encode to WhatsApp
  window.open(`https://wa.me/?text=${encodedText}`, '_blank');
};

const navigation = [
  {
    label: 'KBM (Kegiatan Belajar Mengajar)',
    items: [
      { href: '/guru/dashboard', icon: '📊', label: 'Dashboard' },
      { href: '/guru/jadwal', icon: '📅', label: 'Jadwal Mengajar' },
      { href: '/guru/riwayat-jurnal', icon: '📜', label: 'Riwayat Jurnal' },
    ],
  },
  {
    label: 'Tugas Khusus',
    items: [
      { href: '/guru/tugas-piket', icon: '👮', label: 'Tugas Piket' },
    ],
  },
];
</script>
