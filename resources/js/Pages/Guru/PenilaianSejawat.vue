<template>
  <Head title="Penilaian Rekan Sejawat" />

  <AppLayout
    title="Penilaian Rekan Sejawat"
    :subtitle="`Kelompok Penilai: ${groupLabel} • Kuota: ${assessedCount} / ${maxPeers} Rekan`"
  >
    <div class="max-w-5xl space-y-6">
      <div v-if="!questionnaire" class="rounded-2xl border border-slate-200 p-10 text-center space-y-2" style="background: var(--card)">
        <div class="text-4xl">🤝</div>
        <div class="font-bold text-slate-900">Belum Ada Kuesioner Rekan Sejawat Aktif</div>
        <p class="text-xs text-slate-600">Admin Kurikulum belum mengaktifkan periode penilaian rekan sejawat saat ini.</p>
      </div>

      <template v-else>
        <div class="rounded-2xl border border-indigo-500/30 p-5 flex flex-wrap items-center justify-between gap-4" style="background: var(--card)">
          <div>
            <div class="text-xs font-black uppercase tracking-wider text-indigo-500">{{ questionnaire.judul }}</div>
            <p v-if="questionnaire.deskripsi" class="text-xs text-slate-600 mt-0.5">{{ questionnaire.deskripsi }}</p>
            <div class="text-xs text-slate-700 mt-1">
              Aturan: Anda berada di kelompok <strong>{{ groupLabel }}</strong>. Sistem telah memilihkan otomatis <strong>{{ peers.length }} rekan sejawat</strong> yang wajib Anda nilai.
            </div>
          </div>
          <div class="px-4 py-2 rounded-xl text-xs font-black" :class="assessedCount >= maxPeers ? 'bg-emerald-600 text-white' : 'bg-amber-500 text-white'">
            Terisi: {{ assessedCount }} / {{ maxPeers }} Rekan
          </div>
        </div>

        <!-- Daftar Rekan -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          <div
            v-for="p in peers"
            :key="p.id_guru"
            class="rounded-2xl border p-4 flex flex-col justify-between gap-3"
            :class="p.sudah_dinilai ? 'border-emerald-500/40' : 'border-slate-200'"
            style="background: var(--card)"
          >
            <div>
              <div class="flex items-center justify-between gap-2">
                <div class="font-bold text-sm text-slate-900">{{ p.nama_guru }}</div>
                <span v-if="p.sudah_dinilai" class="px-2 py-0.5 rounded-full bg-emerald-600 text-white text-[10px] font-bold">✓ Dinilai</span>
              </div>
              <div class="text-[11px] text-slate-500 mt-0.5">Kode: {{ p.kode_guru }}</div>
              <div v-if="p.jabatan_struktural" class="text-[11px] text-indigo-500 font-semibold mt-0.5">{{ p.jabatan_struktural }}</div>
            </div>

            <button
              type="button"
              @click="openModal(p)"
              :disabled="!p.sudah_dinilai && assessedCount >= maxPeers"
              class="w-full py-2 rounded-xl text-xs font-bold transition-colors disabled:opacity-40 disabled:cursor-not-allowed"
              :class="p.sudah_dinilai ? 'bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-200' : 'bg-indigo-600 hover:bg-indigo-500 text-white'"
            >
              {{ p.sudah_dinilai ? '✏️ Perbarui Penilaian' : (assessedCount >= maxPeers ? 'Kuota 3/3 Terpenuhi' : '⭐ Nilai Rekan Ini') }}
            </button>
          </div>
        </div>

        <div v-if="!peers || peers.length === 0" class="rounded-2xl border border-slate-200 p-8 text-center text-xs text-slate-500" style="background: var(--card)">
          Tidak ada rekan guru lain pada kelompok {{ groupLabel }}.
        </div>
      </template>

      <!-- Modal Penilaian -->
      <div v-if="selectedPeer" class="fixed inset-0 z-50 bg-black/75 backdrop-blur-sm flex items-center justify-center p-4">
        <form @submit.prevent="submit" class="w-full max-w-xl rounded-2xl border border-slate-200 bg-white overflow-hidden shadow-2xl flex flex-col max-h-[85vh]">
          <div class="px-5 py-4 border-b border-slate-200 bg-slate-100 flex items-center justify-between">
            <div>
              <h3 class="font-black text-sm text-slate-900">Nilai Rekan: {{ selectedPeer.nama_guru }}</h3>
              <p class="text-[11px] text-slate-600">Berikan penilaian objektif (1 = Kurang, 5 = Sangat Baik)</p>
            </div>
            <button type="button" @click="selectedPeer = null" class="text-slate-600 hover:text-slate-900 font-bold text-lg">✕</button>
          </div>

          <div class="p-5 overflow-y-auto space-y-4">
            <div v-for="(q, idx) in questionnaire.questions" :key="q.id_q_question" class="p-3.5 rounded-xl border border-slate-200 bg-slate-50 space-y-2">
              <div class="text-xs font-bold text-slate-900">{{ idx + 1 }}. {{ q.pertanyaan }}</div>
              <div class="flex items-center gap-1.5">
                <button
                  v-for="star in 5"
                  :key="star"
                  type="button"
                  @click="form.responses[q.id_q_question] = star"
                  class="text-2xl"
                  :class="(form.responses[q.id_q_question] || 0) >= star ? 'text-amber-400' : 'text-slate-300'"
                >
                  ★
                </button>
              </div>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1">Komentar / Masukan (Opsional)</label>
              <textarea
                v-model="form.komentar"
                rows="2"
                placeholder="Apresiasi atau saran membangun untuk rekan..."
                class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900"
              ></textarea>
            </div>
          </div>

          <div class="px-5 py-3.5 border-t border-slate-200 bg-slate-100 flex justify-end gap-2">
            <button type="button" @click="selectedPeer = null" class="px-4 py-2 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-700">Batal</button>
            <button type="submit" :disabled="form.processing || !allAnswered" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-black disabled:opacity-40">
              {{ form.processing ? 'Menyimpan...' : '💾 Simpan Penilaian' }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
  questionnaire: Object,
  groupLabel: String,
  maxPeers: Number,
  assessedCount: Number,
  peers: Array,
});

const selectedPeer = ref(null);
const form = useForm({
  id_questionnaire: null,
  id_guru_target: null,
  responses: {},
  komentar: '',
});

const openModal = (peer) => {
  selectedPeer.value = peer;
  form.id_questionnaire = props.questionnaire.id_questionnaire;
  form.id_guru_target = peer.id_guru;
  form.responses = {};
  form.komentar = '';
};

const allAnswered = computed(() => {
  return (props.questionnaire?.questions || []).every((q) => (form.responses[q.id_q_question] || 0) >= 1);
});

const submit = () => {
  form.post('/guru/penilaian-sejawat', {
    preserveScroll: true,
    onSuccess: () => {
      selectedPeer.value = null;
    },
  });
};
</script>
