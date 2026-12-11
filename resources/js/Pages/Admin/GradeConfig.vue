<template>
  <Head title="Konfigurasi Bobot Nilai" />

  <AppLayout
    title="Konfigurasi Bobot Penilaian Rapor"
    subtitle="Atur persentase bobot Tengah Semester & Akhir Semester yang langsung dipakai kalkulasi nilai rapor"
  >
    <form @submit.prevent="submit" class="max-w-4xl mx-auto space-y-6">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <!-- TENGAH SEMESTER -->
        <div class="rounded-2xl border border-slate-200 p-6" style="background: var(--card)">
          <div class="flex items-center justify-between mb-2">
            <h3 class="font-bold text-slate-900 text-base">Rapor Tengah Semester ({{ terms.sts_short }})</h3>
            <span
              class="px-2.5 py-1 rounded-full text-xs font-black"
              :class="midTotal === 100 ? 'bg-emerald-500/20 text-emerald-400' : 'bg-rose-500/20 text-rose-400'"
            >
              Total: {{ midTotal }}%
            </span>
          </div>
          <p class="text-xs text-slate-600 mb-5">Digunakan oleh kalkulasi rapor tengah semester pada halaman guru & siswa.</p>

          <div class="space-y-4">
            <div>
              <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Bobot Kehadiran / Absensi (%)</label>
              <input v-model.number="form.mid.bobot_absensi" type="number" min="0" max="100" class="w-full bg-black/30 border border-slate-200 rounded-xl px-4 py-2.5 text-sm text-slate-900" />
            </div>
            <div>
              <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Bobot {{ terms.formatif_label }} (%)</label>
              <input v-model.number="form.mid.bobot_formatif" type="number" min="0" max="100" class="w-full bg-black/30 border border-slate-200 rounded-xl px-4 py-2.5 text-sm text-slate-900" />
            </div>
            <div>
              <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Bobot {{ terms.sts_short }} (%)</label>
              <input v-model.number="form.mid.bobot_sts" type="number" min="0" max="100" class="w-full bg-black/30 border border-slate-200 rounded-xl px-4 py-2.5 text-sm text-slate-900" />
            </div>
          </div>
        </div>

        <!-- AKHIR SEMESTER -->
        <div class="rounded-2xl border border-slate-200 p-6" style="background: var(--card)">
          <div class="flex items-center justify-between mb-2">
            <h3 class="font-bold text-slate-900 text-base">Rapor Akhir Semester ({{ terms.sas_short }})</h3>
            <span
              class="px-2.5 py-1 rounded-full text-xs font-black"
              :class="endTotal === 100 ? 'bg-emerald-500/20 text-emerald-400' : 'bg-rose-500/20 text-rose-400'"
            >
              Total: {{ endTotal }}%
            </span>
          </div>
          <p class="text-xs text-slate-600 mb-5">Digunakan oleh kalkulasi rapor akhir semester pada halaman guru & siswa.</p>

          <div class="space-y-4">
            <div>
              <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Bobot Kehadiran / Absensi (%)</label>
              <input v-model.number="form.end.bobot_absensi" type="number" min="0" max="100" class="w-full bg-black/30 border border-slate-200 rounded-xl px-4 py-2.5 text-sm text-slate-900" />
            </div>
            <div>
              <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Bobot {{ terms.formatif_label }} (%)</label>
              <input v-model.number="form.end.bobot_formatif" type="number" min="0" max="100" class="w-full bg-black/30 border border-slate-200 rounded-xl px-4 py-2.5 text-sm text-slate-900" />
            </div>
            <div class="grid grid-cols-2 gap-3">
              <div>
                <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Bobot {{ terms.sts_short }} (%)</label>
                <input v-model.number="form.end.bobot_sts" type="number" min="0" max="100" class="w-full bg-black/30 border border-slate-200 rounded-xl px-4 py-2.5 text-sm text-slate-900" />
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Bobot {{ terms.sas_short }} (%)</label>
                <input v-model.number="form.end.bobot_sas" type="number" min="0" max="100" class="w-full bg-black/30 border border-slate-200 rounded-xl px-4 py-2.5 text-sm text-slate-900" />
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="flex justify-end">
        <button
          type="submit"
          :disabled="form.processing || midTotal !== 100 || endTotal !== 100"
          class="px-6 py-3 rounded-xl font-bold text-sm bg-indigo-600 hover:bg-indigo-500 text-white transition-all disabled:opacity-50 shadow-lg shadow-indigo-500/20"
        >
          {{ form.processing ? 'Menyimpan...' : '💾 Simpan Konfigurasi Bobot Nilai' }}
        </button>
      </div>
    </form>
  </AppLayout>
</template>

<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
  gradeConfig: Object,
  midConfig: Object,
  endConfig: Object,
});

const page = usePage();
const terms = computed(() => page.props.app?.curriculum?.terminology || {
  formatif_label: 'Formatif',
  sts_short: 'STS',
  sas_short: 'SAS',
});

const form = useForm({
  mid: {
    bobot_absensi: props.midConfig?.bobot_absensi ?? 10,
    bobot_formatif: props.midConfig?.bobot_formatif ?? 60,
    bobot_sts: props.midConfig?.bobot_sts ?? 30,
    bobot_sas: props.midConfig?.bobot_sas ?? 0,
  },
  end: {
    bobot_absensi: props.endConfig?.bobot_absensi ?? 0,
    bobot_formatif: props.endConfig?.bobot_formatif ?? 60,
    bobot_sts: props.endConfig?.bobot_sts ?? 15,
    bobot_sas: props.endConfig?.bobot_sas ?? 25,
  },
});

const midTotal = computed(() => Number(form.mid.bobot_absensi) + Number(form.mid.bobot_formatif) + Number(form.mid.bobot_sts));
const endTotal = computed(() => Number(form.end.bobot_absensi) + Number(form.end.bobot_formatif) + Number(form.end.bobot_sts) + Number(form.end.bobot_sas));

const submit = () => {
  if (midTotal.value !== 100 || endTotal.value !== 100) {
    window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Total bobot masing-masing rapor harus 100%!', type: 'error' } }));
    return;
  }
  form.post('/admin/grade-config', { preserveScroll: true });
};
</script>
