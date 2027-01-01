<template>
  <Head title="Riwayat & Tinjauan Izin/Sakit Guru" />

  <AppLayout
    title="Riwayat & Tinjauan Sakit/Izin Guru"
    subtitle="Pengajuan guru langsung aktif otomatis; Admin dapat menyetujui permanen atau membatalkan agar otomatis tercatat ALPA"
  >
    <div class="space-y-5 max-w-6xl">
      <div class="flex flex-wrap items-center gap-2">
        <button
          v-for="st in filterTabs"
          :key="st.value"
          type="button"
          @click="filterStatus(st.value)"
          class="min-h-[40px] px-3.5 py-2 rounded-xl text-xs font-bold border transition-all cursor-pointer"
          :class="statusFilter === st.value ? 'bg-indigo-600 border-indigo-600 text-white' : 'bg-slate-100 border-slate-200 text-slate-700 hover:bg-slate-200'"
        >
          {{ st.label }}
          <span v-if="st.value === 'PENDING' && pendingCount > 0" class="ml-1.5 px-1.5 py-0.5 rounded-full bg-amber-500 text-slate-950 text-[11px] tabular-nums">{{ pendingCount }}</span>
        </button>
      </div>

      <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
        <div class="overflow-x-auto">
          <table class="w-full text-left">
            <thead>
              <tr class="border-b border-slate-200 bg-slate-100 text-xs font-bold uppercase text-slate-600">
                <th class="px-4 py-3">Guru</th>
                <th class="px-4 py-3">Tanggal</th>
                <th class="px-4 py-3">Jenis &amp; Alasan</th>
                <th class="px-4 py-3">Foto Bukti</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3 text-right">Aksi Admin</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!requests || requests.length === 0">
                <td colspan="6" class="px-5 py-12 text-center text-sm text-slate-500">Tidak ada pengajuan Sakit/Izin guru.</td>
              </tr>
              <tr v-for="r in requests" :key="r.id" class="border-b border-slate-200 text-sm">
                <td class="px-4 py-3.5">
                  <div class="font-bold text-slate-900">{{ r.nama_guru }}</div>
                  <div class="text-xs text-slate-500">Kode: {{ r.kode_guru }}</div>
                </td>
                <td class="px-4 py-3.5 font-mono text-slate-900 whitespace-nowrap tabular-nums">
                  {{ r.tanggal_mulai }} <span v-if="r.tanggal_selesai !== r.tanggal_mulai">s.d. {{ r.tanggal_selesai }}</span>
                </td>
                <td class="px-4 py-3.5 max-w-sm">
                  <span class="px-2 py-0.5 rounded bg-slate-100 border border-slate-200 text-xs font-bold mr-1.5">{{ r.jenis }}</span>
                  <span class="text-slate-700">{{ r.alasan }}</span>
                  <div v-if="r.catatan_kurikulum" class="text-xs text-indigo-600 mt-1">Catatan: {{ r.catatan_kurikulum }}</div>
                </td>
                <td class="px-4 py-3.5">
                  <a :href="r.foto_bukti" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-indigo-500/15 text-indigo-600 text-xs font-bold hover:bg-indigo-500/25">
                    <NavIcon name="eye" :size="14" />
                    <span>Lihat Bukti</span>
                  </a>
                </td>
                <td class="px-4 py-3.5 whitespace-nowrap">
                  <span v-if="r.status === 'APPROVED'" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-500/15 text-emerald-700 text-xs font-bold">
                    <NavIcon name="check" :size="12" /> Terverifikasi
                  </span>
                  <span v-else-if="r.status === 'REJECTED'" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-rose-500/15 text-rose-700 text-xs font-bold">
                    <NavIcon name="x" :size="12" /> Dibatalkan (ALPA)
                  </span>
                  <span v-else class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-500/15 text-amber-700 text-xs font-bold">
                    <NavIcon name="clock" :size="12" /> Aktif • Belum Ditinjau
                  </span>
                </td>
                <td class="px-4 py-3.5 text-right whitespace-nowrap">
                  <div class="inline-flex items-center gap-1.5">
                    <button
                      v-if="r.status === 'PENDING'"
                      type="button"
                      @click="approve(r.id)"
                      class="min-h-[38px] px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold cursor-pointer"
                    >
                      Setujui
                    </button>
                    <button
                      v-if="r.status !== 'REJECTED'"
                      type="button"
                      @click="reject(r.id)"
                      class="min-h-[38px] px-3 py-1.5 rounded-lg border border-rose-500/40 bg-rose-500/10 hover:bg-rose-500/20 text-rose-700 text-xs font-bold cursor-pointer"
                    >
                      Batalkan → Alpa
                    </button>
                    <span v-if="r.status === 'REJECTED'" class="text-xs text-slate-500">Sudah Alpa</span>
                  </div>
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
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import NavIcon from '@/Components/NavIcon.vue';

defineProps({
  requests: Array,
  statusFilter: String,
  pendingCount: Number,
});

const filterTabs = [
  { value: 'ALL', label: 'Semua' },
  { value: 'PENDING', label: 'Belum Ditinjau' },
  { value: 'APPROVED', label: 'Terverifikasi' },
  { value: 'REJECTED', label: 'Dibatalkan (Alpa)' },
];

const filterStatus = (st) => {
  router.get('/admin/izin-guru', { status: st }, { preserveState: false });
};

const approve = (id) => {
  router.post(`/admin/izin-guru/${id}/approve`, {}, { preserveScroll: true });
};

const reject = (id) => {
  const note = window.prompt('Alasan pembatalan (otomatis mengubah status guru menjadi ALPA):');
  if (note === null) return;
  router.post(`/admin/izin-guru/${id}/reject`, {
    catatan_kurikulum: note || 'Dibatalkan oleh Kurikulum (otomatis menjadi ALPA)',
  }, { preserveScroll: true });
};
</script>
