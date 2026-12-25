<script setup lang="ts">
/**
 * Tabel perbandingan "Sekarang" ↔ "Diajukan" satu pengajuan perubahan Data Umum (`GET biodata/pengajuan/{id}` →
 * `perubahan`). Dipakai dialog proses (B-04) dan tampilan pemilik di Data Umum (B-20 penutup, MAKE-014).
 * CR-232 (Figma `2446:36005`): header abu V5; kolom "Diajukan" disorot latar `warning-soft` (judul kolom tetap main).
 */
import { labelKolomBiodata } from '../dataUmum.config'
import type { PerubahanBiodata } from '../types'

/** Kode kolom biodata (COMMENT DDL, sama dengan DataUmumView). */
const LABEL_KODE: Record<string, Record<string, string>> = {
  jenis_kelamin: { '1': 'Laki-laki', '2': 'Perempuan' },
  status_pernikahan: { '1': 'Menikah', '2': 'Tidak Menikah' },
}

defineProps<{ perubahan: PerubahanBiodata[] }>()

function tampil(p: PerubahanBiodata, sisi: 'lama' | 'baru'): string {
  const v = p[sisi]
  if (p.kolom === 'foto') return v ? 'Ada foto' : 'Tanpa foto'
  return v === null || v === '' ? '—' : (LABEL_KODE[p.kolom]?.[String(v)] ?? String(v))
}
</script>

<template>
  <p v-if="perubahan.length === 0" class="text-body2 text-v5-text-muted">Tidak ada kolom yang berubah.</p>
  <div v-else class="overflow-hidden rounded-v5-md border border-slate-200">
    <table class="w-full border-collapse text-left text-body2" data-testid="perubahan-biodata">
      <thead>
        <tr class="bg-slate-50 text-[0.8125rem] font-semibold text-v5-text">
          <th scope="col" class="px-3 py-2.5 max-sm:px-2">Kolom</th>
          <th scope="col" class="px-3 py-2.5 max-sm:px-2">Sekarang</th>
          <th scope="col" class="bg-warning-soft px-3 py-2.5 max-sm:px-2" data-ui="kolom-diajukan">Diajukan</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <tr v-for="p in perubahan" :key="p.kolom" :data-kolom="p.kolom">
          <td class="px-3 py-2.5 max-sm:px-2 text-v5-text break-words">{{ labelKolomBiodata(p.kolom) }}</td>
          <td class="px-3 py-2.5 max-sm:px-2 text-v5-text-muted [overflow-wrap:anywhere]">{{ tampil(p, 'lama') }}</td>
          <td class="bg-warning-soft px-3 py-2.5 max-sm:px-2 font-medium text-v5-text [overflow-wrap:anywhere]" data-ui="kolom-diajukan">{{ tampil(p, 'baru') }}</td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
