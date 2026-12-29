<script setup lang="ts">
/**
 * Tabel nilai Detail Review / Detail History (CR-241): Kolom · Sekarang · Diajukan (biodata Menunggu) atau Kolom ·
 * Diajukan (riwayat/usulan dan pengajuan final — P-6: tanpa snapshot historis). Label & teks dari server (`*_tampil`).
 * Gaya mengikuti `PerubahanBiodataTabel` (header abu V5, kolom Diajukan disorot `warning-soft`).
 */
export interface BarisApproval {
  kunci: string
  label: string
  sekarang?: string
  diajukan: string
}

defineProps<{ baris: BarisApproval[]; denganSekarang?: boolean }>()
</script>

<template>
  <div class="overflow-x-auto rounded-v5-md border border-slate-200">
    <table class="w-full border-collapse text-left text-body2" data-testid="perubahan-approval">
      <thead>
        <tr class="bg-slate-50 text-[0.8125rem] font-semibold text-v5-text">
          <th scope="col" class="px-3 py-2.5 max-sm:px-2" :class="denganSekarang ? '' : 'w-2/5'">Kolom</th>
          <th v-if="denganSekarang" scope="col" class="px-3 py-2.5 max-sm:px-2">Sekarang</th>
          <th scope="col" class="bg-warning-soft px-3 py-2.5 max-sm:px-2" data-ui="kolom-diajukan">Diajukan</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <tr v-for="b in baris" :key="b.kunci" :data-kolom="b.kunci">
          <td class="px-3 py-2.5 max-sm:px-2 text-v5-text break-words">{{ b.label }}</td>
          <td v-if="denganSekarang" class="px-3 py-2.5 max-sm:px-2 text-v5-text-muted [overflow-wrap:anywhere]" data-ui="kolom-sekarang">{{ b.sekarang ?? '—' }}</td>
          <td class="bg-warning-soft px-3 py-2.5 max-sm:px-2 font-medium text-v5-text [overflow-wrap:anywhere]" data-ui="kolom-diajukan">{{ b.diajukan }}</td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
