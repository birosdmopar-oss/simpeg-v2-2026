<script setup lang="ts">
/**
 * Isian Tahap 1 di Detail Kasus (K-36, CR-260): ringkasan isian registrasi + "Ubah isian registrasi" selama kasus di Tahap 1 dan
 * berjalan (panel ini hanya dipasang saat itu; sesudah Tahap 1 selesai isian terkunci). Form = `FormRegistrasi`; simpan lewat
 * `ConfirmDialog` (FD-07) → PATCH hanya kolom yang berubah (`patchRegistrasi`). Identitas pelapor tidak dimuat (K-10): hanya
 * dikirim bila PIC memilih "Ganti pelapor". 422 per kolom dan 409 ditangani induk (`simpan` → false = tetap di mode ubah).
 */
import { computed, reactive, ref } from 'vue'

import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import { UiButton } from '@/shared/ui'

import { LABEL_PELAPOR } from '../constants'
import { formatTanggal, hariIniLokal, isianDariKasus, patchRegistrasi, periksaRegistrasi } from '../kasus'
import type { IsianRegistrasi, Kasus, PegawaiRingkas, ReferensiDisiplin } from '../types'

import FormRegistrasi from './FormRegistrasi.vue'

const props = defineProps<{
  kasus: Kasus
  referensi: ReferensiDisiplin | null
  galat: Record<string, string>
  menyimpan: boolean
  simpan: (patch: Record<string, unknown>) => Promise<boolean>
}>()

const mengubah = ref(false)
const konfirmasi = ref(false)
const galatKlien = ref<Record<string, string>>({})
const pelaporDiganti = ref(false)
const terlapor = ref<PegawaiRingkas | null>(null)
const pelaporPegawai = ref<PegawaiRingkas | null>(null)
let awal: IsianRegistrasi = isianDariKasus(props.kasus)
const isian = reactive<IsianRegistrasi>({ ...awal })

const galatTampil = computed(() => ({ ...props.galat, ...galatKlien.value }))
const patch = computed(() => patchRegistrasi(awal, isian, pelaporDiganti.value))
const adaPerubahan = computed(() => Object.keys(patch.value).length > 0)
const labelSumber = computed(() => props.referensi?.sumber.find((s) => s.kode === props.kasus.sumber)?.label ?? '—')

const ringkasan = computed<[string, string][]>(() => [
  ['Jenis sumber', labelSumber.value],
  ['Tanggal informasi diterima', formatTanggal(props.kasus.tgl_diterima)],
  ['Nomor dokumen sumber', props.kasus.nomor_sumber || '—'],
  ['Asal-usul bukti', props.kasus.asal_bukti || '—'],
  ['Pelapor', props.kasus.pelapor_jenis ? LABEL_PELAPOR[props.kasus.pelapor_jenis] : '—'],
  ['Terlapor', `${props.kasus.terlapor.nama} · ${props.kasus.terlapor.nip}`],
  ['Uraian', props.kasus.uraian || '—'],
])

function mulai(): void {
  awal = isianDariKasus(props.kasus)
  Object.assign(isian, awal)
  const t = props.kasus.terlapor
  terlapor.value = { nip: t.nip, nama: t.nama, jabatan: t.jabatan, unit: t.unit }
  pelaporPegawai.value = null
  pelaporDiganti.value = false
  galatKlien.value = {}
  mengubah.value = true
}

function ubah(kolom: keyof IsianRegistrasi, nilai: string | number | null): void {
  ;(isian as Record<keyof IsianRegistrasi, unknown>)[kolom] = nilai
  delete galatKlien.value[kolom]
}

function gantiPelapor(): void {
  pelaporDiganti.value = true
  Object.assign(isian, { pelapor_jenis: 'pegawai', nip_pelapor: '', pelapor_nama: '', pelapor_kontak: '' })
}

function pilihTerlapor(p: PegawaiRingkas | null): void {
  terlapor.value = p
  ubah('nip_terlapor', p?.nip ?? '')
}

function pilihPelapor(p: PegawaiRingkas | null): void {
  pelaporPegawai.value = p
  ubah('nip_pelapor', p?.nip ?? '')
}

function mintaSimpan(): void {
  galatKlien.value = periksaRegistrasi(isian, hariIniLokal(), !pelaporDiganti.value)
  if (Object.keys(galatKlien.value).length === 0) konfirmasi.value = true
}

async function konfirmasiSimpan(): Promise<void> {
  const berhasil = await props.simpan(patch.value)
  konfirmasi.value = false
  if (berhasil) mengubah.value = false
}
</script>

<template>
  <div data-testid="disiplin-isian-tahap1">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
      <h3 class="text-sm font-semibold text-slate-900">Isian registrasi</h3>
      <UiButton
        v-if="!mengubah"
        variant="secondary"
        appearance="outline"
        size="sm"
        :disabled="menyimpan"
        data-testid="disiplin-t1-ubah"
        @click="mulai"
      >
        Ubah isian registrasi
      </UiButton>
    </div>

    <dl v-if="!mengubah" class="grid gap-2 text-sm" data-testid="disiplin-t1-ringkasan">
      <div v-for="[label, nilai] in ringkasan" :key="label" class="grid gap-1 sm:grid-cols-[12rem_1fr]">
        <dt class="text-slate-500">{{ label }}</dt>
        <dd class="whitespace-pre-line text-slate-900">{{ nilai }}</dd>
      </div>
    </dl>

    <form v-else class="flex flex-col gap-4" novalidate data-testid="disiplin-t1-form" @submit.prevent="mintaSimpan">
      <FormRegistrasi
        :isian="isian"
        :referensi="referensi"
        :galat="galatTampil"
        :terlapor="terlapor"
        :pelapor-pegawai="pelaporPegawai"
        :pelapor-tersimpan="!pelaporDiganti"
        @ubah="ubah"
        @update:terlapor="pilihTerlapor"
        @update:pelapor-pegawai="pilihPelapor"
        @ganti-pelapor="gantiPelapor"
      />
      <div class="flex justify-end gap-2">
        <UiButton variant="secondary" appearance="outline" :disabled="menyimpan" data-testid="disiplin-t1-batal" @click="mengubah = false">Batal</UiButton>
        <UiButton type="submit" :disabled="!adaPerubahan || menyimpan" data-testid="disiplin-t1-simpan">Simpan perubahan</UiButton>
      </div>
    </form>

    <ConfirmDialog
      v-model:open="konfirmasi"
      title="Simpan perubahan isian registrasi?"
      description="Isian Tahap 1 diperbarui. Bila terlapor diganti, data terlapor disalin ulang dari SIMPEG. Isian ini terkunci setelah Tahap 1 diselesaikan."
      confirm-label="Ya, simpan"
      :loading="menyimpan"
      keep-open
      @confirm="konfirmasiSimpan"
    />
  </div>
</template>
