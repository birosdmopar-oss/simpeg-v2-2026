<script setup lang="ts">
/**
 * Pemilih pegawai untuk input admin (role 1): pencarian server `GET pegawai?search=` (min. 3 huruf, debounce 300 ms).
 * Memilih saran memancarkan `pilih(nip)`; mengetik ulang memancarkan `pilih('')` sampai saran dipilih lagi.
 * Dipakai form PMK (dan dapat dipakai form Modul C lain).
 *
 * CR-234 (audit C B1–B4): memakai `UiPencarianServer` (kotak cari V5 berikon, status petunjuk/memuat/kosong/galat,
 * hasil server tanpa saring ulang, pilih lewat indeks saran). `nip` dikosongkan induk → kotak ikut dikosongkan lewat
 * `kosongkan()`; pengosongan akibat ketikan pengguna sendiri tidak mengosongkan kotak (fokus & ketikan tetap, R1 P1).
 */
import { ref, useTemplateRef, watch } from 'vue'

import { pegawaiService } from '@/features/kepegawaian/services/pegawai.service'
import { UiPencarianServer, type SaranServer } from '@/shared/ui'

const props = withDefaults(defineProps<{ nip?: string; invalid?: boolean; error?: string; label?: string }>(), { nip: '', invalid: false, error: '', label: 'Pegawai' })
const emit = defineEmits<{ pilih: [nip: string] }>()

const kotak = useTemplateRef<{ kosongkan: () => void }>('kotak')
/** true = nip dikosongkan karena pengguna mengetik ulang (bukan oleh induk) → kotak jangan dikosongkan. */
const dariKetik = ref(false)
watch(
  () => props.nip,
  (nip, lama) => {
    if (nip === '' && lama && !dariKetik.value) kotak.value?.kosongkan()
    dariKetik.value = false
  },
)

function labelPegawai(p: { nip: string; nama: string; glr_awal: string | null; glr_akhir: string | null }): string {
  const nama = [p.glr_awal, p.nama].filter(Boolean).join(' ') + (p.glr_akhir ? `, ${p.glr_akhir}` : '')
  return `${p.nip} — ${nama}`
}

async function cari(kata: string): Promise<SaranServer[]> {
  const hasil = await pegawaiService.list({ page: 1, per_page: 10, search: kata })
  return hasil.items.map((p) => ({ value: p.nip, label: labelPegawai(p) }))
}

function onUbah(): void {
  if (!props.nip) return
  dariKetik.value = true
  emit('pilih', '')
}
</script>

<template>
  <div data-testid="pegawai-picker">
    <UiPencarianServer
      ref="kotak"
      :cari="cari"
      :label="label"
      label-terlihat
      required
      :invalid="invalid || !!error"
      teks-petunjuk="Ketik minimal 3 huruf NIP atau nama pegawai."
      teks-memuat="Mencari pegawai..."
      teks-kosong="Pegawai tidak ditemukan."
      teks-galat="Pencarian pegawai gagal. Coba lagi."
      testid="pegawai-picker-cari"
      @pilih="(nip) => emit('pilih', nip)"
      @ubah="onUbah"
    />
    <span v-if="error" role="alert" class="block text-caption text-danger">{{ error }}</span>
    <span v-else-if="nip" class="block text-caption text-v5-text-muted" data-testid="pegawai-picker-terpilih">NIP terpilih: {{ nip }}</span>
  </div>
</template>
