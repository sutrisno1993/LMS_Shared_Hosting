<template>
  <Head :title="`Evaluasi Wali Kelas ${kelas.nama_kelas}`" />

  <div class="min-h-screen bg-[#f8fafc] text-slate-900 py-8 px-4">
    <div class="max-w-2xl mx-auto space-y-6">
      <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-2">
        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-indigo-50 text-indigo-700 text-xs font-bold">
          <span>⭐</span> Kuesioner Wali Murid
        </div>
        <h1 class="text-xl font-black text-slate-900">{{ questionnaire.judul }}</h1>
        <p v-if="questionnaire.deskripsi" class="text-xs text-slate-600">{{ questionnaire.deskripsi }}</p>
        <div class="pt-2 border-t border-slate-200 flex flex-wrap gap-4 text-xs text-slate-700">
          <span>🏫 Kelas: <strong>{{ kelas.nama_kelas }}</strong></span>
          <span>👨‍🏫 Wali Kelas: <strong>{{ kelas.wali_kelas }}</strong></span>
        </div>
      </div>

      <div v-if="$page.props.flash?.success" class="rounded-xl border border-emerald-300 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">
        ✅ {{ $page.props.flash.success }}
      </div>
      <div v-if="$page.props.flash?.error" class="rounded-xl border border-rose-300 bg-rose-50 p-4 text-sm font-semibold text-rose-800">
        ⚠️ {{ $page.props.flash.error }}
      </div>

      <div v-if="!questionnaire.is_active" class="rounded-2xl border border-amber-300 bg-amber-50 p-6 text-center text-sm font-semibold text-amber-800">
        Kuesioner evaluasi Wali Kelas ini sedang ditutup oleh Admin Kurikulum.
      </div>

      <form v-else @submit.prevent="submit" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-5">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">Pilih Nama Putra/Putri Anda *</label>
            <select
              v-model="form.id_siswa"
              required
              class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-xs font-semibold text-slate-900 outline-none focus:border-indigo-500"
            >
              <option value="" disabled>-- Pilih Nama Siswa --</option>
              <option
                v-for="s in students"
                :key="s.id_siswa"
                :value="s.id_siswa"
                :disabled="answeredSet.has(s.id_siswa)"
              >
                {{ s.nama_siswa }} ({{ s.nis }}){{ answeredSet.has(s.id_siswa) ? ' — Sudah Diisi' : '' }}
              </option>
            </select>
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">Nama Orang Tua / Wali *</label>
            <input
              v-model="form.parent_name"
              type="text"
              required
              placeholder="Contoh: Ibu Siti / Bapak Ahmad"
              class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-xs text-slate-900 outline-none focus:border-indigo-500"
            />
          </div>
        </div>

        <div class="space-y-4 pt-2 border-t border-slate-200">
          <div class="text-xs font-bold uppercase tracking-wider text-slate-500">Penilaian Kinerja Wali Kelas (1 = Kurang, 5 = Sangat Baik)</div>
          <div
            v-for="(q, idx) in questionnaire.questions"
            :key="q.id_q_question"
            class="p-4 rounded-xl border border-slate-200 bg-slate-50 space-y-2"
          >
            <div class="text-sm font-semibold text-slate-900">{{ idx + 1 }}. {{ q.pertanyaan }}</div>
            <div class="flex items-center gap-2">
              <button
                v-for="star in 5"
                :key="star"
                type="button"
                @click="form.responses[q.id_q_question] = star"
                class="text-2xl transition-transform hover:scale-110"
                :class="(form.responses[q.id_q_question] || 0) >= star ? 'text-amber-400' : 'text-slate-300'"
              >
                ★
              </button>
              <span class="text-xs font-bold text-slate-600 ml-2">
                {{ form.responses[q.id_q_question] ? `${form.responses[q.id_q_question]} / 5` : 'Pilih bintang' }}
              </span>
            </div>
          </div>
        </div>

        <div>
          <label class="block text-xs font-bold text-slate-700 mb-1.5">Saran &amp; Masukan untuk Wali Kelas (Opsional)</label>
          <textarea
            v-model="form.komentar"
            rows="3"
            placeholder="Tuliskan apresiasi atau masukan membangun..."
            class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-xs text-slate-900 outline-none focus:border-indigo-500"
          ></textarea>
        </div>

        <button
          type="submit"
          :disabled="form.processing || !allAnswered"
          class="w-full py-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-black shadow disabled:opacity-40 disabled:cursor-not-allowed"
        >
          {{ form.processing ? 'Mengirim...' : '📤 Kirim Penilaian Wali Kelas' }}
        </button>
      </form>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps({
  token: String,
  questionnaire: Object,
  kelas: Object,
  students: Array,
  answeredStudentIds: { type: Array, default: () => [] },
});

const answeredSet = computed(() => new Set(props.answeredStudentIds || []));

const form = useForm({
  id_siswa: '',
  parent_name: '',
  responses: {},
  komentar: '',
});

const allAnswered = computed(() => {
  if (!form.id_siswa || !form.parent_name) return false;
  return (props.questionnaire?.questions || []).every((q) => (form.responses[q.id_q_question] || 0) >= 1);
});

const submit = () => {
  form.post(`/evaluasi-walas/${props.token}/${props.kelas.id_kelas}`, {
    preserveScroll: true,
    onSuccess: () => {
      form.reset();
    },
  });
};
</script>
