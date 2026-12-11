<template>
  <Head title="Capaian Belajar & Nilai Rapor" />

  <AppLayout
    title="Laporan Nilai & Capaian Belajar"
    subtitle="Pantau nilai formatif, STS, SAS, serta hasil kalkulasi Nilai Rapor Anda secara berkala"
    :navigation="navigation"
  >
    <div class="max-w-5xl mx-auto space-y-6">

      <!-- Header -->
      <div class="flex items-center justify-between border-b border-slate-200 pb-4">
        <h2 class="text-lg font-bold text-slate-900">Nilai Akademik Anda</h2>
        <span class="text-xs text-slate-600">TA {{ academicYear }} ({{ currTerms.curriculum_badge }})</span>
      </div>

      <!-- Detail Nilai per Mapel -->
      <div class="space-y-4">
        <div v-for="mapel in nilaiList" :key="mapel.id"
             class="rounded-2xl border border-slate-200 overflow-hidden transition-all hover:border-indigo-500/20"
             style="background: var(--card)">
          
          <div class="px-5 py-4 border-b border-slate-200 flex items-start justify-between cursor-pointer hover:bg-slate-100" @click="mapel.expanded = !mapel.expanded">
            <div class="space-y-1">
              <h3 class="font-bold text-base text-slate-900 hover:text-indigo-400 transition-colors">{{ mapel.nama }}</h3>
              <p class="text-xs text-slate-600">Guru: {{ mapel.guru }} | KKM: <span class="text-indigo-400 font-bold">{{ mapel.kkm }}</span></p>
            </div>
            
            <div class="flex items-center gap-6">
              <!-- Rapor Tengah Semester -->
              <div class="text-center">
                <div class="text-lg font-black" :class="mapel.mid?.nilai_rapor < mapel.kkm ? 'text-rose-400' : 'text-slate-800'">
                  {{ mapel.mid?.nilai_rapor ?? '-' }}
                </div>
                <div class="text-[9px] font-bold text-slate-500 uppercase tracking-wider">Rapor Tengah</div>
              </div>

              <!-- Rapor Akhir Semester -->
              <div class="text-center border-l border-slate-200 pl-4">
                <div class="text-xl font-black text-emerald-400" :class="mapel.end?.nilai_rapor < mapel.kkm ? 'text-rose-400' : 'text-emerald-400'">
                  {{ mapel.end?.nilai_rapor ?? '-' }}
                </div>
                <div class="text-[9px] font-bold text-slate-500 uppercase tracking-wider">Rapor Akhir</div>
              </div>

              <div class="text-slate-500 text-lg transition-transform duration-200" :class="{ 'rotate-180': mapel.expanded }">▼</div>
            </div>
          </div>

          <!-- Expanded Detail (Capaian Kompetensi) -->
          <div v-if="mapel.expanded" class="p-5 bg-black/20 text-sm space-y-6">
            <!-- Deskripsi Capaian Rapor -->
            <div>
              <h4 class="font-bold text-slate-600 mb-2 text-[10px] uppercase tracking-wider">Deskripsi Capaian Kompetensi</h4>
              <p class="text-slate-700 leading-relaxed text-xs">
                {{ mapel.deskripsi }}
              </p>
            </div>
            
            <!-- Formulas Breakdown Columns -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <!-- Rapor Tengah -->
              <div class="rounded-xl border border-slate-200 p-4 bg-slate-100 space-y-2">
                <div class="text-[10px] font-bold text-indigo-400 uppercase tracking-widest border-b border-slate-200 pb-1">
                  Kalkulasi Rapor Tengah Semester
                </div>
                <div class="grid grid-cols-3 gap-2 text-center text-xs">
                  <div class="bg-black/20 p-2 rounded">
                    <span class="block text-[8px] text-slate-500 uppercase">Absensi ({{ midWeights.bobot_absensi }}%)</span>
                    <span class="font-bold text-amber-400">{{ mapel.mid?.absensi }}%</span>
                  </div>
                  <div class="bg-black/20 p-2 rounded">
                    <span class="block text-[8px] text-slate-500 uppercase">{{ currTerms.formatif_label }} ({{ midWeights.bobot_formatif }}%)</span>
                    <span class="font-bold text-indigo-300">{{ mapel.mid?.formatif ?? '-' }}</span>
                  </div>
                  <div class="bg-black/20 p-2 rounded">
                    <span class="block text-[8px] text-slate-500 uppercase">{{ currTerms.sts_short }} ({{ midWeights.bobot_sts }}%)</span>
                    <span class="font-bold text-purple-300">{{ mapel.mid?.sts ?? '-' }}</span>
                  </div>
                </div>
              </div>

              <!-- Rapor Akhir -->
              <div class="rounded-xl border border-slate-200 p-4 bg-slate-100 space-y-2">
                <div class="text-[10px] font-bold text-emerald-400 uppercase tracking-widest border-b border-slate-200 pb-1">
                  Kalkulasi Rapor Akhir Semester
                </div>
                <div class="grid grid-cols-4 gap-2 text-center text-xs">
                  <div class="bg-black/20 p-2 rounded">
                    <span class="block text-[8px] text-slate-500 uppercase">{{ currTerms.formatif_label }} ({{ endWeights.bobot_formatif }}%)</span>
                    <span class="font-bold text-indigo-300">{{ mapel.end?.formatif ?? '-' }}</span>
                  </div>
                  <div class="bg-black/20 p-2 rounded">
                    <span class="block text-[8px] text-slate-500 uppercase">{{ currTerms.sts_short }} ({{ endWeights.bobot_sts }}%)</span>
                    <span class="font-bold text-purple-300">{{ mapel.end?.sts ?? '-' }}</span>
                  </div>
                  <div class="bg-black/20 p-2 rounded">
                    <span class="block text-[8px] text-slate-500 uppercase">{{ currTerms.sas_short }} ({{ endWeights.bobot_sas }}%)</span>
                    <span class="font-bold text-green-300">{{ mapel.end?.sas ?? '-' }}</span>
                  </div>
                  <div class="bg-black/20 p-2 rounded">
                    <span class="block text-[8px] text-slate-500 uppercase">Absensi ({{ endWeights.bobot_absensi }}%)</span>
                    <span class="font-bold text-slate-700">{{ endWeights.bobot_absensi > 0 ? (mapel.end?.absensi ?? 100) + '%' : '-' }}</span>
                  </div>
                </div>
              </div>
            </div>

            <!-- Formative Details (TP Breakdown) -->
            <div class="pt-4 border-t border-slate-200 space-y-3">
              <h4 class="font-bold text-slate-600 text-[10px] uppercase tracking-wider">Detail Nilai {{ currTerms.formatif_label }} ({{ currTerms.tp_label }})</h4>
              <div class="divide-y divide-slate-200">
                <div v-for="tp in mapel.details" :key="tp.id_tp" class="py-2.5 flex items-start justify-between gap-4">
                  <div class="flex-1 space-y-0.5">
                    <div class="flex items-center gap-2">
                      <span class="text-xs font-bold text-indigo-400 font-mono">{{ tp.kode_tp }}</span>
                      <span class="px-1.5 py-0.2 bg-slate-100 border border-slate-200 text-[8px] font-bold text-slate-600 rounded">
                        Sem {{ tp.semester }}
                      </span>
                    </div>
                    <p class="text-xs text-slate-700">{{ tp.deskripsi_tp }}</p>
                  </div>
                  
                  <div class="shrink-0">
                    <span v-if="tp.nilai === null" class="px-2.5 py-1 text-[10px] font-bold rounded-lg bg-slate-500/10 text-slate-600 border border-slate-200">
                      Belum Dinilai
                    </span>
                    <span v-else-if="tp.status === 'BELUM_TERCAPAI'" class="px-2.5 py-1 text-[10px] font-bold rounded-lg bg-rose-500/10 text-rose-400 border border-rose-500/20" :title="'Di bawah KKM ' + mapel.kkm">
                      🔴 {{ tp.nilai }} (Perbaikan)
                    </span>
                    <span v-else class="px-2.5 py-1 text-[10px] font-bold rounded-lg bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                      🟢 {{ tp.nilai }}
                    </span>
                  </div>
                </div>
              </div>
            </div>
          </div>

        </div>

        <div v-if="!nilaiList || nilaiList.length === 0" class="rounded-2xl border border-slate-200 p-12 text-center text-slate-500 bg-[#ffffff]">
          Tidak ada data nilai hasil belajar siswa saat ini.
        </div>
      </div>

    </div>
  </AppLayout>
</template>

<script setup>
import { Head, usePage } from '@inertiajs/vue3';
import { ref, watch, computed } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
  nilaiList: Array,
  midConfig: Object,
  endConfig: Object,
});

const page = usePage();
const academicYear = computed(() => page.props.app?.settings?.academic_year || '2026/2027');
const currTerms = computed(() => page.props.app?.curriculum?.terminology || {
  curriculum_badge: 'Kurikulum Merdeka',
  formatif_label: 'Formatif',
  tp_label: 'Tujuan Pembelajaran',
  sts_short: 'STS',
  sas_short: 'SAS',
});
const midWeights = computed(() => props.midConfig || { bobot_absensi: 10, bobot_formatif: 60, bobot_sts: 30 });
const endWeights = computed(() => props.endConfig || { bobot_absensi: 0, bobot_formatif: 60, bobot_sts: 15, bobot_sas: 25 });

const navigation = [
  {
    label: 'Akademik',
    items: [
      { href: '/siswa/dashboard', icon: '🏠', label: 'Beranda' },
      { href: '/siswa/scan-qr', icon: '📷', label: 'Scan QR Presensi', badge: 'Live' },
      { href: '/siswa/materi', icon: '📁', label: 'Materi Belajar' },
      { href: '/siswa/jadwal', icon: '📅', label: 'Jadwal Kelas' },
    ],
  },
  {
    label: 'Laporan',
    items: [
      { href: '/siswa/nilai', icon: '📊', label: 'Nilai & Capaian' },
      { href: '/siswa/kuesioner', icon: '📝', label: 'Evaluasi Pembelajaran' },
    ],
  },
];

const nilaiList = ref([]);

watch(() => props.nilaiList, (newVal) => {
  if (newVal) {
    nilaiList.value = newVal.map(n => ({ ...n, expanded: false }));
  }
}, { immediate: true });
</script>
