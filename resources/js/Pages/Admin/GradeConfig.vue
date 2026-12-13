<template>
  <Head title="Kebijakan Penilaian & Kewenangan Kurikulum" />

  <AppLayout
    title="Kebijakan Penilaian Kurikulum Merdeka & Rapor"
    subtitle="Atur skema pengolahan nilai Sumatif TP, aturan remedial, serta otorisasi monitoring kurikulum"
  >
    <div class="max-w-5xl mx-auto space-y-8">
      <!-- FORM 1: SKEMA PENILAIAN RAPOR & REMEDIAL -->
      <form @submit.prevent="submitPolicy" class="rounded-2xl border border-slate-200 p-6 space-y-6" style="background: var(--card)">
        <div>
          <h3 class="text-base font-extrabold text-slate-900">1. Skema Perhitungan Nilai Akademik Rapor</h3>
          <p class="text-xs text-slate-500 mt-0.5">
            Pada Kurikulum Merdeka, latihan <strong>Formatif</strong> dan <strong>Kehadiran</strong> dipantau terpisah (0% nilai akademik) dan bukti tugas sumatif tidak dihitung ganda.
          </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <label
            class="p-4 rounded-2xl border-2 cursor-pointer transition-all space-y-1.5"
            :class="form.skema_penilaian === 'MURNI_TP' ? 'border-indigo-600 bg-indigo-500/5' : 'border-slate-200 bg-slate-100'"
          >
            <div class="flex items-center gap-2">
              <input type="radio" value="MURNI_TP" v-model="form.skema_penilaian" />
              <span class="font-extrabold text-sm text-slate-900">Mode Murni TP (100% Rata-Rata Sumatif TP)</span>
            </div>
            <p class="text-xs text-slate-600 pl-6">
              Nilai rapor murni berasal dari rata-rata seluruh Tujuan Pembelajaran (TP) yang dinilai melalui Tugas Sumatif, Proyek, Praktik, atau Ulangan Harian.
            </p>
          </label>

          <label
            class="p-4 rounded-2xl border-2 cursor-pointer transition-all space-y-1.5"
            :class="form.skema_penilaian === 'KOMBINASI_TP_SAS' ? 'border-indigo-600 bg-indigo-500/5' : 'border-slate-200 bg-slate-100'"
          >
            <div class="flex items-center gap-2">
              <input type="radio" value="KOMBINASI_TP_SAS" v-model="form.skema_penilaian" />
              <span class="font-extrabold text-sm text-slate-900">Mode Kombinasi (Rata-Rata TP + STS/SAS)</span>
            </div>
            <p class="text-xs text-slate-600 pl-6">
              Menggabungkan Rata-Rata Sumatif TP dengan ujian akhir tengah/akhir semester (STS/SAS) tanpa mencampur Formatif atau Absensi.
            </p>
          </label>
        </div>

        <!-- Pengaturan Persentase jika Mode Kombinasi dipilih -->
        <div v-if="form.skema_penilaian === 'KOMBINASI_TP_SAS'" class="grid grid-cols-1 md:grid-cols-2 gap-5 pt-2">
          <div class="p-4 rounded-xl bg-slate-100 border border-slate-200 space-y-3">
            <div class="flex items-center justify-between">
              <span class="text-xs font-extrabold text-slate-800 uppercase">Rapor Tengah Semester</span>
              <span class="text-xs font-black" :class="midComboTotal === 100 ? 'text-emerald-500' : 'text-rose-500'">Total: {{ midComboTotal }}%</span>
            </div>
            <div class="grid grid-cols-2 gap-3">
              <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Rata-Rata Sumatif TP (%)</label>
                <input v-model.number="form.mid.bobot_sumatif_tp" type="number" min="0" max="100" class="w-full bg-[#ffffff] border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900 font-bold" />
              </div>
              <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Bobot {{ terms.sts_short }} (%)</label>
                <input v-model.number="form.mid.bobot_sts" type="number" min="0" max="100" class="w-full bg-[#ffffff] border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900 font-bold" />
              </div>
            </div>
          </div>

          <div class="p-4 rounded-xl bg-slate-100 border border-slate-200 space-y-3">
            <div class="flex items-center justify-between">
              <span class="text-xs font-extrabold text-slate-800 uppercase">Rapor Akhir Semester</span>
              <span class="text-xs font-black" :class="endComboTotal === 100 ? 'text-emerald-500' : 'text-rose-500'">Total: {{ endComboTotal }}%</span>
            </div>
            <div class="grid grid-cols-3 gap-2.5">
              <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Sumatif TP (%)</label>
                <input v-model.number="form.end.bobot_sumatif_tp" type="number" min="0" max="100" class="w-full bg-[#ffffff] border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900 font-bold" />
              </div>
              <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">{{ terms.sts_short }} (%)</label>
                <input v-model.number="form.end.bobot_sts" type="number" min="0" max="100" class="w-full bg-[#ffffff] border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900 font-bold" />
              </div>
              <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">{{ terms.sas_short }} (%)</label>
                <input v-model.number="form.end.bobot_sas" type="number" min="0" max="100" class="w-full bg-[#ffffff] border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-900 font-bold" />
              </div>
            </div>
          </div>
        </div>

        <!-- Kebijakan Remedial & Versi Kebijakan -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-2 border-t border-slate-200">
          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Kebijakan Perhitungan Nilai Setelah Remedial *</label>
            <select v-model="form.kebijakan_remedial" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 font-semibold">
              <option value="BATAS_KKTP">Maksimal Sebesar Batas KKTP / KKM (Histori Awal Tetap Tersimpan)</option>
              <option value="NILAI_TERAKHIR">Gunakan Nilai Hasil Remedial Terbaru</option>
              <option value="RATA_RATA">Rata-Rata Nilai Awal &amp; Nilai Remedial</option>
            </select>
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Label Versi Kebijakan Periode</label>
            <input v-model="form.policy_version" placeholder="2026.1-KM" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900" />
          </div>
        </div>

        <div class="flex justify-end">
          <button
            type="submit"
            :disabled="form.processing || !isValidCombo"
            class="px-6 py-2.5 rounded-xl font-bold text-sm bg-indigo-600 hover:bg-indigo-500 text-white disabled:opacity-50 cursor-pointer"
          >
            💾 Simpan Kebijakan Penilaian
          </button>
        </div>
      </form>

      <!-- FORM 2: OTORISASI SERVER-SIDE KEWENANGAN ADMIN / TIM KURIKULUM -->
      <div v-if="staffUsers?.length" class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
        <div class="p-5 border-b border-slate-200">
          <h3 class="text-base font-extrabold text-slate-900">2. Kewenangan Monitoring Pembelajaran &amp; Pengesahan Rapor</h3>
          <p class="text-xs text-slate-500 mt-0.5">
            Atur akun Admin atau Guru (Koordinator/Wakasek Kurikulum) yang berhak membuka dashboard Monitoring Kurikulum lintas kelas (divalidasi di server).
          </p>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-left border-collapse text-xs">
            <thead>
              <tr class="bg-slate-100 border-b border-slate-200">
                <th class="px-4 py-3 font-bold text-slate-600 uppercase">Nama Akun</th>
                <th class="px-4 py-3 font-bold text-slate-600 uppercase">Peran</th>
                <th class="px-4 py-3 font-bold text-slate-600 uppercase text-center">Hak Monitoring Kurikulum</th>
                <th class="px-4 py-3 font-bold text-slate-600 uppercase text-right">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
              <tr v-for="u in staffUsers" :key="u.id" class="hover:bg-slate-100">
                <td class="px-4 py-3">
                  <div class="font-bold text-slate-900">{{ u.name }}</div>
                  <div class="text-[11px] text-slate-500">{{ u.email }}</div>
                </td>
                <td class="px-4 py-3 font-mono text-slate-600">{{ u.role }}</td>
                <td class="px-4 py-3 text-center">
                  <span
                    class="px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                    :class="u.can_monitor_curriculum ? 'bg-emerald-500/15 text-emerald-500' : 'bg-slate-100 text-slate-500'"
                  >
                    {{ u.can_monitor_curriculum ? '✓ Diizinkan' : 'Tidak Aktif' }}
                  </span>
                </td>
                <td class="px-4 py-3 text-right">
                  <button
                    type="button"
                    @click="togglePermission(u)"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold border transition-colors cursor-pointer"
                    :class="u.can_monitor_curriculum ? 'border-rose-500/30 text-rose-500 hover:bg-rose-500/10' : 'border-indigo-500/30 text-indigo-500 hover:bg-indigo-500/10'"
                  >
                    {{ u.can_monitor_curriculum ? 'Cabut Akses' : 'Beri Akses Kurikulum' }}
                  </button>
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
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
  gradeConfig: Object,
  midConfig: Object,
  endConfig: Object,
  staffUsers: { type: Array, default: () => [] },
  activeClasses: { type: Array, default: () => [] },
});

const page = usePage();
const terms = computed(() => page.props.app?.curriculum?.terminology || {
  sts_short: 'STS',
  sas_short: 'SAS',
});

const initialSkema = ['MURNI_TP', 'KOMBINASI_TP_SAS'].includes(props.endConfig?.skema_penilaian)
  ? props.endConfig.skema_penilaian
  : 'MURNI_TP';

const form = useForm({
  skema_penilaian: initialSkema,
  kebijakan_remedial: props.endConfig?.kebijakan_remedial || 'BATAS_KKTP',
  policy_version: props.endConfig?.policy_version || '2026.1-KM',
  mid: {
    bobot_sumatif_tp: props.midConfig?.skema_penilaian === 'KOMBINASI_TP_SAS' ? (props.midConfig?.bobot_sumatif_tp ?? 70) : 70,
    bobot_sts: props.midConfig?.skema_penilaian === 'KOMBINASI_TP_SAS' ? (props.midConfig?.bobot_sts ?? 30) : 30,
  },
  end: {
    bobot_sumatif_tp: props.endConfig?.skema_penilaian === 'KOMBINASI_TP_SAS' ? (props.endConfig?.bobot_sumatif_tp ?? 70) : 70,
    bobot_sts: props.endConfig?.skema_penilaian === 'KOMBINASI_TP_SAS' ? (props.endConfig?.bobot_sts ?? 0) : 0,
    bobot_sas: props.endConfig?.skema_penilaian === 'KOMBINASI_TP_SAS' ? (props.endConfig?.bobot_sas ?? 30) : 30,
  },
});

const midComboTotal = computed(() => Number(form.mid.bobot_sumatif_tp || 0) + Number(form.mid.bobot_sts || 0));
const endComboTotal = computed(() => Number(form.end.bobot_sumatif_tp || 0) + Number(form.end.bobot_sts || 0) + Number(form.end.bobot_sas || 0));
const isValidCombo = computed(() => form.skema_penilaian === 'MURNI_TP' || (midComboTotal.value === 100 && endComboTotal.value === 100));

const submitPolicy = () => {
  form.post('/admin/grade-config', { preserveScroll: true });
};

const togglePermission = (u) => {
  router.post('/admin/grade-config/curriculum-permission', {
    user_id: u.id,
    can_monitor_curriculum: !u.can_monitor_curriculum,
    monitoring_class_ids: u.monitoring_class_ids || null,
  }, { preserveScroll: true });
};
</script>
