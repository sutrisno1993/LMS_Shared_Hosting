<template>
  <Head title="Pengajuan Sakit & Izin" />

  <AppLayout
    title="Pengajuan Sakit & Izin Guru"
    subtitle="Pengajuan langsung aktif pada rekap kehadiran Anda dan dapat ditinjau oleh Admin Kurikulum"
  >
    <div class="max-w-5xl space-y-6">
      <!-- Form Pengajuan -->
      <form @submit.prevent="submit" class="rounded-2xl border border-slate-200 p-5 space-y-4" style="background: var(--card)">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h3 class="font-bold text-base text-slate-900 flex items-center gap-2">
            <NavIcon name="heart" :size="18" class="text-indigo-500" />
            <span>Ajukan Sakit / Izin Baru</span>
          </h3>
          <span class="px-2.5 py-1 rounded-full bg-emerald-500/15 text-emerald-700 text-xs font-semibold">
            Langsung aktif saat dikirim
          </span>
        </div>

        <p class="text-sm text-slate-600">
          Begitu dikirim disertai foto bukti, status Sakit/Izin langsung tercatat aktif. Admin Kurikulum dapat meninjau riwayat dan membatalkannya (menjadi Alpa) bila bukti tidak sesuai.
        </p>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div>
            <label class="block text-xs uppercase font-bold text-slate-600 mb-1.5">Jenis Pengajuan *</label>
            <select v-model="form.jenis" class="w-full min-h-[44px] bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm font-bold text-slate-900">
              <option value="SAKIT">Sakit</option>
              <option value="IZIN">Izin</option>
            </select>
          </div>
          <div>
            <label class="block text-xs uppercase font-bold text-slate-600 mb-1.5">Tanggal Mulai *</label>
            <input v-model="form.tanggal_mulai" type="date" required class="w-full min-h-[44px] bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900" />
          </div>
          <div>
            <label class="block text-xs uppercase font-bold text-slate-600 mb-1.5">Tanggal Selesai *</label>
            <input v-model="form.tanggal_selesai" type="date" required class="w-full min-h-[44px] bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900" />
          </div>
        </div>

        <div>
          <label class="block text-xs uppercase font-bold text-slate-600 mb-1.5">Alasan / Keterangan *</label>
          <textarea
            v-model="form.alasan"
            rows="2"
            required
            placeholder="Jelaskan alasan sakit/izin Anda..."
            class="w-full bg-[#f8fafc] border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm text-slate-900"
          ></textarea>
        </div>

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          <div>
            <label class="block text-xs uppercase font-bold text-slate-600 mb-1.5">Foto Bukti (Surat Dokter / Keterangan) *</label>
            <input
              type="file"
              accept="image/*"
              required
              @change="onFileChange"
              class="text-sm text-slate-700"
            />
            <div v-if="form.errors.foto_bukti" class="text-xs font-semibold text-rose-500 mt-1">{{ form.errors.foto_bukti }}</div>
          </div>

          <button
            type="submit"
            :disabled="form.processing"
            class="min-h-[44px] px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-bold shadow-sm disabled:opacity-40 cursor-pointer"
          >
            {{ form.processing ? 'Mengirim...' : 'Kirim & Aktifkan Izin' }}
          </button>
        </div>
      </form>

      <!-- Riwayat Pengajuan -->
      <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
        <div class="px-5 py-4 border-b border-slate-200 font-bold text-base text-slate-900">
          Riwayat Pengajuan Saya
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-left">
            <thead>
              <tr class="border-b border-slate-200 bg-slate-100 text-xs font-bold uppercase text-slate-600">
                <th class="px-4 py-3">Tanggal</th>
                <th class="px-4 py-3">Jenis</th>
                <th class="px-4 py-3">Alasan</th>
                <th class="px-4 py-3">Bukti</th>
                <th class="px-4 py-3">Status</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!requests || requests.length === 0">
                <td colspan="5" class="px-5 py-10 text-center text-sm text-slate-500">Belum ada pengajuan Sakit/Izin.</td>
              </tr>
              <tr v-for="r in requests" :key="r.id" class="border-b border-slate-200 text-sm">
                <td class="px-4 py-3 font-mono text-slate-900 whitespace-nowrap tabular-nums">
                  {{ r.tanggal_mulai }} <span v-if="r.tanggal_selesai !== r.tanggal_mulai">s.d. {{ r.tanggal_selesai }}</span>
                </td>
                <td class="px-4 py-3 font-bold text-slate-900">{{ r.jenis }}</td>
                <td class="px-4 py-3 text-slate-700">
                  <div>{{ r.alasan }}</div>
                  <div v-if="r.catatan_kurikulum" class="text-xs text-indigo-600 mt-0.5">Catatan Kurikulum: {{ r.catatan_kurikulum }}</div>
                </td>
                <td class="px-4 py-3">
                  <a :href="r.foto_bukti" target="_blank" class="text-indigo-600 hover:underline font-semibold">Lihat Foto</a>
                </td>
                <td class="px-4 py-3 whitespace-nowrap">
                  <span v-if="r.status === 'APPROVED'" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-500/15 text-emerald-700 text-xs font-bold">
                    <NavIcon name="check" :size="12" /> Aktif &amp; Terverifikasi
                  </span>
                  <span v-else-if="r.status === 'REJECTED'" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-rose-500/15 text-rose-700 text-xs font-bold">
                    <NavIcon name="x" :size="12" /> Dibatalkan (Jadi Alpa)
                  </span>
                  <span v-else class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-500/15 text-amber-700 text-xs font-bold">
                    <NavIcon name="clock" :size="12" /> Aktif (Menunggu Tinjauan)
                  </span>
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
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import NavIcon from '@/Components/NavIcon.vue';

defineProps({
  requests: Array,
});

const today = new Date().toISOString().slice(0, 10);
const form = useForm({
  jenis: 'SAKIT',
  tanggal_mulai: today,
  tanggal_selesai: today,
  alasan: '',
  foto_bukti: null,
});

const onFileChange = (e) => {
  form.foto_bukti = e.target.files?.[0] || null;
};

const submit = () => {
  form.post('/guru/izin-sakit', {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
      form.alasan = '';
      form.foto_bukti = null;
    },
  });
};
</script>
