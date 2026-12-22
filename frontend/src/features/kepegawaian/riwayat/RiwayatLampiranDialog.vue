<script setup lang="ts">
/**
 * Dialog arsip lampiran satu baris riwayat: satu ArsipTable (B-18, WS-2) per kode `jenis_rwy` jenis itu (unggah, unduh,
 * hapus). Hak dari descriptor tab, pola ArsipTable: unggah = `can_create`/`can_edit`, hapus = `can_delete`/`can_edit`;
 * server tetap menegakkan izin Definisi, lingkup, kunci baris, dan lampiran wajib terakhir.
 *
 * CR-244 (P2-b, Figma Flow 03 frame 2495:65138 "Ganti Dokumen · Dialog"): TAMPILAN saja, alur ikut main (P-8). Kerangka
 * `UiFormDialog` V5 (judul + ×, badan bergulir, latar blur), data baris tampil sebagai isian terkunci hanya-baca (label =
 * kolom tabel jenis itu), lalu kartu lampiran per kode. Judul tetap "Lampiran …" (label aksi AGENTS §1; judul Figma
 * "Ganti Dokumen" = usulan teks). Unggah/hapus tetap langsung lewat ArsipTable (P-18), termasuk mode baca CR-228.
 */
import { computed } from 'vue'

import { UiFormDialog, UiTextField } from '@/shared/ui'

import ArsipTable from '../components/ArsipTable.vue'
import type { RiwayatRow, RiwayatTabDescriptor } from '../types'

import { syaratTerpenuhi, type RiwayatJenisConfig } from './riwayat.config'

const props = withDefaults(
  defineProps<{
    /** CR-228: mode baca (admin pada baris yang sedang ditinjau) — hanya melihat/mengunduh, tanpa unggah/hapus. */
    bacaSaja?: boolean
    open: boolean
    nip: string
    config: RiwayatJenisConfig
    descriptor: RiwayatTabDescriptor
    /** PK baris riwayat (`id_entri` lampiran). */
    idEntri: string
    subject: string
    /** CR-244: data baris (label kolom tabel → nilai tampil) sebagai isian terkunci hanya-baca. */
    ringkasan?: Array<{ label: string; nilai: string }>
    /** CR-361: isi baris, penentu lampiran wajib bersyarat (`wajibBila`). */
    nilai?: RiwayatRow | null
  }>(),
  { bacaSaja: false, ringkasan: () => [], nilai: null },
)
const emit = defineEmits<{ 'update:open': [value: boolean] }>()

/** Lampiran yang tidak wajib untuk baris ini boleh dihapus semua, sama dengan aturan server. */
const lampiran = computed(() => {
  const nilai = Object.fromEntries(Object.entries(props.nilai ?? {}).map(([k, v]) => [k, v === null || v === undefined ? '' : String(v)]))
  return props.config.lampiran.map((def) => ({
    ...def,
    wajib: def.wajib && (!props.nilai || !def.wajibBila || syaratTerpenuhi(def.wajibBila, nilai)),
  }))
})
</script>

<template>
  <UiFormDialog
    :open="open"
    :title="`Lampiran ${subject}`"
    :description="config.title"
    size="lg"
    testid="riwayat-lampiran-dialog"
    :dirty="false"
    @update:open="emit('update:open', $event)"
  >
    <div v-if="ringkasan.length" class="mb-6 grid grid-cols-1 gap-x-6 gap-y-4 md:grid-cols-2" data-testid="riwayat-lampiran-ringkasan">
      <UiTextField
        v-for="(r, i) in ringkasan"
        :key="`${r.label}-${i}`"
        :model-value="r.nilai || '—'"
        :label="r.label"
        readonly
        disabled
        appearance="v5"
        :data-ringkasan="r.label"
      />
    </div>

    <div class="space-y-4">
      <section
        v-for="def in lampiran"
        :key="def.id_riwayat"
        class="rounded-v5-lg border border-v5-border-subtle bg-white p-4"
        :data-testid="`riwayat-lampiran-kartu-${def.id_riwayat}`"
      >
        <ArsipTable
          :nip="nip"
          :target="{ id_riwayat: def.id_riwayat, id_entri: idEntri }"
          :aturan="def"
          :title="def.label"
          :can-upload="!bacaSaja && (descriptor.can_create || descriptor.can_edit)"
          :can-delete="!bacaSaja && (descriptor.can_delete || descriptor.can_edit)"
        />
      </section>
    </div>
  </UiFormDialog>
</template>
