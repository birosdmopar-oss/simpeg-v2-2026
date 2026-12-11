<script setup lang="ts">
/**
 * Isian Tahap 1 Registrasi (prototipe v28 `vRegistrasi`; tanpa frame Figma, PN-D7) — dipakai Registrasi Temuan dan ubah isian
 * Tahap 1 (K-36). Komponen hanya menampilkan; nilai dipegang induk (`ubah(kolom, nilai)`, `update:terlapor`, …).
 * - Terlapor & pelapor pegawai dipilih lewat pencarian nama/NIP (K-35, `PilihPegawaiDisiplin`).
 * - `pelaporTersimpan` (mode ubah): identitas pelapor tidak dimuat (K-10); hanya jenisnya yang tampil, dengan tombol
 *   "Ganti pelapor" untuk mengisi pelapor baru.
 */
import { computed } from 'vue'

import { UiButton, UiCard, UiRadioGroup, UiSelect, UiTextarea, UiTextField } from '@/shared/ui'

import { LABEL_PELAPOR, OPSI_PELAPOR } from '../constants'
import { hariIniLokal } from '../kasus'
import type { IsianRegistrasi, PegawaiRingkas, PelaporJenis, ReferensiDisiplin } from '../types'

import PilihPegawaiDisiplin from './PilihPegawaiDisiplin.vue'

const props = withDefaults(
  defineProps<{
    isian: IsianRegistrasi
    referensi: ReferensiDisiplin | null
    galat: Record<string, string>
    terlapor: PegawaiRingkas | null
    pelaporPegawai: PegawaiRingkas | null
    pelaporTersimpan?: boolean
  }>(),
  { pelaporTersimpan: false },
)

const emit = defineEmits<{
  ubah: [kolom: keyof IsianRegistrasi, nilai: string | number | null]
  'update:terlapor': [pegawai: PegawaiRingkas | null]
  'update:pelaporPegawai': [pegawai: PegawaiRingkas | null]
  gantiPelapor: []
}>()

const hariIni = hariIniLokal()
const opsiSumber = computed(() => (props.referensi?.sumber ?? []).map((s) => ({ value: String(s.kode), label: s.label })))
const sumber = computed(() => (props.isian.sumber === null ? '' : String(props.isian.sumber)))
const keadaan = (kolom: string) => (props.galat[kolom] ? 'error' : 'default')
const teks = (v: string | number | null | undefined): string => String(v ?? '')
</script>

<template>
  <div class="flex flex-col gap-4" data-testid="disiplin-form-registrasi">
    <UiCard title="Sumber informasi">
      <div class="grid gap-4 sm:grid-cols-2">
        <UiSelect
          :model-value="sumber"
          label="Jenis sumber"
          :options="opsiSumber"
          placeholder="Pilih jenis sumber"
          required
          :state="keadaan('sumber')"
          :help-text="galat.sumber"
          data-testid="disiplin-reg-sumber"
          @update:model-value="emit('ubah', 'sumber', $event === '' ? null : Number($event))"
        />
        <UiTextField
          :model-value="isian.tgl_diterima"
          type="date"
          label="Tanggal informasi diterima"
          :max="hariIni"
          required
          :state="keadaan('tgl_diterima')"
          :help-text="galat.tgl_diterima"
          data-testid="disiplin-reg-tgl"
          @update:model-value="emit('ubah', 'tgl_diterima', teks($event))"
        />
        <UiTextField
          :model-value="isian.nomor_sumber"
          label="Nomor dokumen sumber"
          placeholder="Opsional"
          :max-chars="100"
          :state="keadaan('nomor_sumber')"
          :help-text="galat.nomor_sumber"
          data-testid="disiplin-reg-nomor-sumber"
          @update:model-value="emit('ubah', 'nomor_sumber', teks($event))"
        />
      </div>
      <div class="mt-4">
        <UiTextarea
          :model-value="isian.asal_bukti"
          label="Asal-usul bukti"
          :hint="isian.pelapor_jenis === 'anonim' ? 'Wajib untuk laporan anonim.' : 'Opsional.'"
          :required="isian.pelapor_jenis === 'anonim'"
          :max-chars="2000"
          :rows="3"
          :error="galat.asal_bukti"
          testid="disiplin-reg-asal-bukti"
          @update:model-value="emit('ubah', 'asal_bukti', teks($event))"
        />
      </div>
    </UiCard>

    <UiCard title="Pelapor">
      <div v-if="pelaporTersimpan" class="flex flex-wrap items-center justify-between gap-3" data-testid="disiplin-reg-pelapor-tersimpan">
        <div class="text-sm">
          <p class="text-slate-900">{{ LABEL_PELAPOR[isian.pelapor_jenis] }}</p>
          <p v-if="isian.pelapor_jenis !== 'anonim'" class="text-xs text-slate-500">
            Identitas pelapor tersimpan dan dirahasiakan; tidak dimuat di sini.
          </p>
        </div>
        <UiButton variant="secondary" appearance="outline" size="sm" data-testid="disiplin-reg-ganti-pelapor" @click="emit('gantiPelapor')">
          Ganti pelapor
        </UiButton>
      </div>
      <template v-else>
        <UiRadioGroup
          :model-value="isian.pelapor_jenis"
          :options="OPSI_PELAPOR"
          label="Jenis pelapor"
          direction="column"
          @update:model-value="emit('ubah', 'pelapor_jenis', String($event) as PelaporJenis)"
        />
        <div v-if="isian.pelapor_jenis === 'pegawai'" class="mt-4 max-w-xl">
          <PilihPegawaiDisiplin
            :pegawai="pelaporPegawai"
            label="Pelapor"
            untuk="pelapor"
            :error="galat.nip_pelapor"
            hint="Identitas pelapor hanya dapat dibuka PIC dan setiap pembukaan dicatat."
            testid="disiplin-reg-pelapor"
            @update:pegawai="emit('update:pelaporPegawai', $event)"
          />
        </div>
        <div v-else-if="isian.pelapor_jenis === 'manual'" class="mt-4 grid gap-4 sm:grid-cols-2">
          <UiTextField
            :model-value="isian.pelapor_nama"
            label="Nama pelapor"
            :max-chars="150"
            required
            :state="keadaan('pelapor_nama')"
            :help-text="galat.pelapor_nama"
            data-testid="disiplin-reg-nama-pelapor"
            @update:model-value="emit('ubah', 'pelapor_nama', teks($event))"
          />
          <UiTextField
            :model-value="isian.pelapor_kontak"
            label="Kontak pelapor"
            placeholder="Opsional"
            :max-chars="150"
            :state="keadaan('pelapor_kontak')"
            :help-text="galat.pelapor_kontak"
            data-testid="disiplin-reg-kontak-pelapor"
            @update:model-value="emit('ubah', 'pelapor_kontak', teks($event))"
          />
        </div>
      </template>
    </UiCard>

    <UiCard title="Pegawai yang dilaporkan">
      <div class="max-w-xl">
        <PilihPegawaiDisiplin
          :pegawai="terlapor"
          label="Terlapor"
          untuk="terlapor"
          :error="galat.nip_terlapor"
          hint="Pegawai aktif berjenis PNS atau PPPK."
          testid="disiplin-reg-terlapor"
          @update:pegawai="emit('update:terlapor', $event)"
        />
      </div>
      <div class="mt-4">
        <UiTextarea
          :model-value="isian.uraian"
          label="Uraian singkat dugaan pelanggaran"
          :max-chars="2000"
          :rows="4"
          required
          :error="galat.uraian"
          testid="disiplin-reg-uraian"
          @update:model-value="emit('ubah', 'uraian', teks($event))"
        />
      </div>
    </UiCard>
  </div>
</template>
