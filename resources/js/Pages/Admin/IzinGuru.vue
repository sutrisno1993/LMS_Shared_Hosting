<template>
  <Head title="Persetujuan Izin & Sakit Guru" />

  <AppLayout
    title="Persetujuan Sakit & Izin Guru"
    subtitle="ACC pengajuan otomatis memperbarui kehadiran harian & sesi KBM guru yang terlewat dari ALPA menjadi SAKIT/IZIN"
  >
    <div class="space-y-5">
      <div class="flex flex-wrap items-center gap-2">
        <button
          v-for="st in ['ALL', 'PENDING', 'APPROVED', 'REJECTED']"
          :key="st"
          type="button"
          @click="filterStatus(st)"
          class="px-3.5 py-2 rounded-xl text-xs font-bold border transition-all"
          :class="statusFilter === st ? 'bg-indigo-600 border-indigo-600 text-white' : 'bg-slate-100 border-slate-200 text-slate-700 hover:bg-slate-200'"
        >
          {{ st === 'ALL' ? 'Semua' : st }}
          <span v-if="st === 'PENDING' && pendingCount > 0" class="ml-1 px-1.5 py-0.5 rounded-full bg-rose-500 text-white text-[10px]">{{ pendingCount }}</span>
        </button>
      </div>

      <div class="rounded-2xl border border-slate-200 overflow-hidden" style="background: var(--card)">
        <div class="overflow-x-auto">
          <table class="w-full text-left">
            <thead>
              <tr class="border-b border-slate-200 bg-slate-100 text-[10px] font-bold uppercase text-slate-600">
                <th class="px-4 py-3">Guru</th>
                <th class="px-4 py-3">Tanggal</th>
                <th class="px-4 py-3">Jenis &amp; Alasan</th>
                <th class="px-4 py-3">Foto Bukti</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!requests || requests.length === 0">
                <td colspan="6" class="px-5 py-12 text-center text-xs text-slate-500">Tidak ada pengajuan Sakit/Izin guru.</td>
              </tr>
              <tr v-for="r in requests" :key="r.id" class="border-b border-slate-200 text-xs">
                <td class="px-4 py-3.5">
                  <div class="font-bold text-slate-900">{{ r.nama_guru }}</div>
                  <div class="text-[10px] text-slate-500">Kode: {{ r.kode_guru }}</div>
                </td>
                <td class="px-4 py-3.5 font-mono text-slate-900 whitespace-nowrap">
                  {{ r.tanggal_mulai }} <span v-if="r.tanggal_selesai !== r.tanggal_mulai">s.d. {{ r.tanggal_selesai }}</span>
                </td>
                <td class="px-4 py-3.5 max-w-sm">
                  <span class="px-2 py-0.5 rounded bg-slate-100 border border-slate-200 text-[10px] font-black mr-1.5">{{ r.jenis }}</span>
                  <span class="text-slate-700">{{ r.alasan }}</span>
                  <div v-if="r.catatan_kurikulum" class="text-[11px] text-indigo-500 mt-1">Catatan: {{ r.catatan_kurikulum }}</div>
                </td>
                <td class="px-4 py-3.5">
                  <a :href="r.foto_bukti" target="_blank" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-indigo-500/15 text-indigo-500 font-bold hover:bg-indigo-500/25">
                    🖼️ Lihat Bukti
                  </a>
                </td>
                <td class="px-4 py-3.5">
                  <span v-if="r.status === 'APPROVED'" class="px-2.5 py-1 rounded-full bg-emerald-600 text-white text-[10px] font-bold">✓ Disetujui</span>
                  <span v-else-if="r.status === 'REJECTED'" class="px-2.5 py-1 rounded-full bg-rose-600 text-white text-[10px] font-bold">✕ Ditolak</span>
                  <span v-else class="px-2.5 py-1 rounded-full bg-amber-500 text-white text-[10px] font-bold">⏳ Pending</span>
                </td>
                <td class="px-4 py-3.5 text-right whitespace-nowrap">
                  <div v-if="r.status === 'PENDING'" class="inline-flex gap-1.5">
                    <button
                      type="button"
                      @click="approve(r.id)"
                      class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold"
                    >
                      ✓ ACC
                    </button>
                    <button
                      type="button"
                      @click="reject(r.id)"
                      class="px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold"
                    >
                      ✕ Tolak
                    </button>
                  </div>
                  <span v-else class="text-[11px] text-slate-500">Selesai</span>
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

defineProps({
  requests: Array,
  statusFilter: String,
  pendingCount: Number,
});

const filterStatus = (st) => {
  router.get('/admin/izin-guru', { status: st }, { preserveState: false });
};

const approve = (id) => {
  router.post(`/admin/izin-guru/${id}/approve`, {}, { preserveScroll: true });
};

const reject = (id) => {
  const note = window.prompt('Alasan penolakan (opsional):') || 'Ditolak oleh Kurikulum';
  router.post(`/admin/izin-guru/${id}/reject`, { catatan_kurikulum: note }, { preserveScroll: true });
};
</script>
