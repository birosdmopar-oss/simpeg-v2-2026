<script setup lang="ts">
/**
 * Isian Koreksi dan Pemulihan FD-21 (PRD §7.7/§7.8, prototipe v31 `fieldsHtml` mode koreksi; kontrak MAKE-516): dasar, hasil
 * (`ubah` hukuman pengganti / `tanggal` tanggal mulai benar / `batal`), nomor & tanggal dasar (opsional), tiga butir pemulihan.
 * PATCH sebagian lewat `simpan` (kunci koreksi saja). Dokumen DK.1 (wajib bernomor/bertanggal; jadi lampiran SK riwayat untuk
 * ubah/tanggal, keputusan 8 & 13) dan DK.2 di daftar dokumen panel.
 */
import { computed, ref, watch } from 'vue'

import { UiCheckbox, UiNotice, UiSelect, UiTextField } from '@/shared/ui'

import { CATATAN_KOREKSI_BATAL, LABEL_CEK_KOREKSI, LABEL_TINGKAT, OPSI_DASAR_KOREKSI, OPSI_HASIL_KOREKSI } from '../constants'
import { formatTanggal, hariIniLokal } from '../kasus'
import type { JenisHukuman, Kasus, Koreksi, ReferensiDisiplin } from '../types'

const props = defineProps<{
  kasus: Kasus
  koreksi: Koreksi
  referensi: ReferensiDisiplin | null
  galat: Record<string, string>
  menyimpan: boolean
}>()

const emit = defineEmits<{ simpan: [patch: Record<string, unknown>] }>()

const k = computed(() => props.koreksi)
const hariIni = hariIniLokal()

const opsiPengganti = computed(() => {
  const semula = k.value.hukuman_semula?.id ?? null
  const daftar: JenisHukuman[] = (props.referensi?.jenis_hukuman?.[props.kasus.terlapor.jenis_asn] ?? []).filter((j) => j.status === 1 && j.id !== semula)
  return daftar.map((j) => ({ value: String(j.id), label: `${LABEL_TINGKAT[j.tingkat]} — ${j.nama}` }))
})

const nomorDasar = ref('')
watch(
  () => k.value.nomor_dasar,
  (v) => {
    nomorDasar.value = v ?? ''
  },
  { immediate: true },
)
function simpanNomor(): void {
  if (nomorDasar.value.trim() === (k.value.nomor_dasar ?? '').trim()) return
  emit('simpan', { nomor_dasar: nomorDasar.value.trim() === '' ? null : nomorDasar.value.trim() })
}

const cek = ['cek_riwayat', 'cek_blokir', 'cek_keuangan'] as const
const st = (kolom: string) => (props.galat[kolom] ? 'error' : 'default')
</script>

<template>
  <fieldset class="flex flex-col gap-5" :aria-busy="menyimpan || undefined" data-testid="disiplin-isian-koreksi">
    <legend class="sr-only">Isian koreksi dan pemulihan</legend>
    <div class="grid gap-4 sm:grid-cols-3">
      <UiSelect
        :model-value="k.dasar ?? ''"
        :options="OPSI_DASAR_KOREKSI"
        label="Dasar koreksi"
        placeholder="Pilih dasar koreksi"
        required
        :state="st('dasar')"
        :help-text="galat.dasar"
        data-testid="disiplin-kor-dasar"
        @update:model-value="emit('simpan', { dasar: $event === '' ? null : $event })"
      />
      <UiSelect
        :model-value="k.hasil ?? ''"
        :options="OPSI_HASIL_KOREKSI"
        label="Hasil"
        placeholder="Pilih hasil koreksi"
        required
        :state="st('hasil')"
        :help-text="galat.hasil"
        data-testid="disiplin-kor-hasil"
        @update:model-value="emit('simpan', { hasil: $event === '' ? null : $event })"
      />
      <div class="text-sm">
        <p class="text-slate-500">Tenggat pemulihan</p>
        <p class="text-slate-900" data-testid="disiplin-kor-batas">{{ formatTanggal(k.batas) }} · parameter P04</p>
      </div>
    </div>
    <div class="grid gap-4 sm:grid-cols-2">
      <UiTextField
        v-model="nomorDasar"
        label="Nomor dasar (opsional)"
        :max-chars="100"
        :state="st('nomor_dasar')"
        :help-text="galat.nomor_dasar ?? 'Nomor putusan atau keputusan yang menjadi dasar koreksi'"
        data-testid="disiplin-kor-nomor-dasar"
        @blur="simpanNomor"
      />
      <UiTextField
        :model-value="k.tgl_dasar ?? ''"
        type="date"
        label="Tanggal dasar (opsional)"
        :max="hariIni"
        :state="st('tgl_dasar')"
        :help-text="galat.tgl_dasar"
        data-testid="disiplin-kor-tgl-dasar"
        @update:model-value="emit('simpan', { tgl_dasar: $event === '' ? null : $event })"
      />
    </div>

    <div v-if="k.hasil === 'ubah'" class="grid gap-4 sm:grid-cols-2" data-testid="disiplin-kor-ubah">
      <div class="text-sm">
        <p class="text-slate-500">Hukuman semula</p>
        <p class="text-slate-900">{{ k.hukuman_semula?.nama ?? '—' }}</p>
      </div>
      <UiSelect
        :model-value="k.id_jenis_hukuman_pengganti ? String(k.id_jenis_hukuman_pengganti) : ''"
        :options="opsiPengganti"
        label="Hukuman pengganti"
        placeholder="Pilih hukuman pengganti"
        searchable
        required
        :state="st('id_jenis_hukuman_pengganti')"
        :help-text="galat.id_jenis_hukuman_pengganti ?? 'Masa, pemblokiran, dan dampak keuangan baru mengikuti tabel Jenis Hukuman'"
        data-testid="disiplin-kor-pengganti"
        @update:model-value="emit('simpan', { id_jenis_hukuman_pengganti: $event === '' ? null : Number($event) })"
      />
    </div>
    <div v-else-if="k.hasil === 'tanggal'" class="grid gap-4 sm:grid-cols-2" data-testid="disiplin-kor-tanggal">
      <div class="text-sm">
        <p class="text-slate-500">Tanggal berlaku semula</p>
        <p class="text-slate-900">{{ formatTanggal(k.tgl_efektif_semula) }}</p>
      </div>
      <UiTextField
        :model-value="k.tgl_mulai_benar ?? ''"
        type="date"
        label="Tanggal mulai berlaku yang benar"
        required
        :state="st('tgl_mulai_benar')"
        :help-text="galat.tgl_mulai_benar ?? 'Masa berakhir dan pemblokiran dihitung ulang'"
        data-testid="disiplin-kor-mulai"
        @update:model-value="emit('simpan', { tgl_mulai_benar: $event === '' ? null : $event })"
      />
    </div>
    <UiNotice v-else-if="k.hasil === 'batal'" tone="info" data-testid="disiplin-kor-batal">{{ CATATAN_KOREKSI_BATAL }}</UiNotice>

    <div class="flex flex-col gap-2" role="group" aria-labelledby="disiplin-kor-pulih-judul" data-testid="disiplin-kor-pulih">
      <p id="disiplin-kor-pulih-judul" class="text-sm font-medium text-slate-900">Daftar pemulihan</p>
      <div v-for="c in cek" :key="c" :data-testid="`disiplin-kor-${c}`">
        <UiCheckbox
          :model-value="k[c]"
          :label="LABEL_CEK_KOREKSI[c]"
          :disabled="menyimpan"
          :invalid="!!galat[c]"
          @update:model-value="emit('simpan', { [c]: $event ? 1 : 0 })"
        />
      </div>
    </div>
  </fieldset>
</template>
