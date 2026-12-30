<script setup lang="ts">
/**
 * Isian Tahap 2 · Verifikasi (PRD §7.4, prototipe v28 `stagePanel` + `bkHtml`). Setiap perubahan dikirim sebagai PATCH
 * sebagian lewat `simpan` (pilihan: segera; teks: saat blur bila berubah); induk memegang request dan penanganan 409.
 * - K-29: pernyataan benturan tanpa nilai bawaan (null sampai dijawab).
 * - K-32: hasil "gabung" mengisi kode alasan G01 otomatis, tanpa pilihan.
 * - K-31: penanda itikad buruk hanya untuk hasil "hentikan" dengan pelapor teridentifikasi (bukan anonim); K-43: "Bukti dan dasar
 *   penilaian" wajib (sama dengan Tahap 5).
 * - Jalur Kode Etik tampil nonaktif ("Menunggu arahan pimpinan", K-3).
 * - Kewenangan "Dialihkan ke instansi lain" ⇔ hasil "alihkan" (AC-D03.5): diisi/dikosongkan otomatis mengikuti hasil.
 * - K-46: perkiraan pola "Di luar Tabel 1 (lainnya)" (kode 0) wajib uraian perbuatan ≤ 200 karakter; ganti pola mengosongkan
 *   uraian (server).
 */
import { computed, ref, watch } from 'vue'

import { UiCheckbox, UiNotice, UiRadioGroup, UiSelect, UiTextarea, UiTextField } from '@/shared/ui'

import {
  CATATAN_GABUNG,
  CATATAN_PELAPOR_ANONIM,
  DASAR_BENTURAN,
  DASAR_JALUR,
  DASAR_KEWENANGAN,
  DASAR_POLA_LAINNYA,
  KODE_GABUNG,
  MAKS_URAIAN_POLA,
  OPSI_BENTURAN,
  OPSI_BENTURAN_PIHAK,
  OPSI_BENTURAN_TINDAK,
  OPSI_HASIL,
  OPSI_JALUR,
  POLA_LAINNYA,
} from '../constants'
import { opsiKasusInduk } from '../kasus'
import type { HasilVerifikasi, Kasus, KasusItem, ReferensiDisiplin, Verifikasi } from '../types'

const KEWENANGAN_ALIHKAN = 'instansi'

const props = defineProps<{
  kasus: Kasus
  verifikasi: Verifikasi | null
  referensi: ReferensiDisiplin | null
  /** Galat konsistensi dari `kelengkapan.galat` / 422 `isian_tidak_konsisten`. */
  galat: Record<string, string>
  /** Kandidat kasus induk (kasus berjalan lain) untuk hasil "gabung". */
  kandidatInduk: KasusItem[]
  menyimpan: boolean
}>()

const emit = defineEmits<{ simpan: [patch: Record<string, unknown>] }>()

const v = computed(() => props.verifikasi)
const hasil = computed(() => v.value?.hasil ?? null)

const opsiKewenangan = computed(() =>
  (props.referensi?.kewenangan ?? [])
    .filter((k) => (hasil.value === 'alihkan' ? k.kode === KEWENANGAN_ALIHKAN : k.kode !== KEWENANGAN_ALIHKAN))
    .map((k) => ({ value: k.kode, label: k.label })),
)
const opsiPola = computed(() =>
  (props.referensi?.pola ?? []).map((p) => ({ value: String(p.kode), label: p.kode === POLA_LAINNYA ? p.label : `${p.kode} · ${p.label}` })),
)
const polaLainnya = computed(() => v.value?.pola_perkiraan === POLA_LAINNYA)
const opsiKodeAlasan = computed(() =>
  (props.referensi?.kode_alasan ?? [])
    .filter((k) => k.kelompok === hasil.value && k.status === 1)
    .map((k) => ({ value: k.kode, label: `${k.kode} — ${k.alasan}` })),
)
const alasanGabung = computed(() => props.referensi?.kode_alasan.find((k) => k.kode === KODE_GABUNG)?.alasan ?? '')
/** K-37: 100 kasus aktif, terlapor yang sama di atas, label "nomor · nama terlapor" (pencarian server = backlog). */
const opsiInduk = computed(() => opsiKasusInduk(props.kandidatInduk, props.kasus))
const tampilItikad = computed(() => hasil.value === 'hentikan' && props.kasus.pelapor_jenis !== 'anonim')
/** CR-269 (v31 `itkFields`): pelapor anonim → catatan pengganti isian itikad buruk. */
const catatanAnonim = computed(() => hasil.value === 'hentikan' && props.kasus.pelapor_jenis === 'anonim')

/** Pilih hasil: kolom turunan ikut diselaraskan dalam satu PATCH. */
function pilihHasil(nilai: string): void {
  const h = nilai as HasilVerifikasi
  const patch: Record<string, unknown> = { hasil: h, kode_alasan: h === 'gabung' ? KODE_GABUNG : null }
  if (h === 'alihkan') patch.kewenangan = KEWENANGAN_ALIHKAN
  else if (v.value?.kewenangan === KEWENANGAN_ALIHKAN) patch.kewenangan = null
  if (h !== 'alihkan') patch.tujuan_pengalihan = null
  if (h !== 'gabung') patch.id_kasus_induk = null
  if (h !== 'hentikan' && props.kasus.itikad_buruk) Object.assign(patch, { itikad_buruk: 0, itikad_buruk_catatan: null })
  emit('simpan', patch)
}

function pilih(kolom: string, nilai: string | null): void {
  emit('simpan', { [kolom]: nilai === '' ? null : nilai })
}

function pilihBenturan(nilai: string): void {
  const patch: Record<string, unknown> = { benturan: nilai }
  if (nilai === 'tidak') Object.assign(patch, { benturan_pihak: null, benturan_uraian: null, benturan_tindak: null })
  emit('simpan', patch)
}

// Teks: draf lokal, disimpan saat blur bila berubah.
const tujuan = ref('')
const uraianPola = ref('')
const uraianBenturan = ref('')
const catatanItikad = ref('')
watch(
  () => [v.value?.tujuan_pengalihan, v.value?.pola_lainnya_uraian, v.value?.benturan_uraian, props.kasus.itikad_buruk_catatan],
  () => {
    tujuan.value = v.value?.tujuan_pengalihan ?? ''
    uraianPola.value = v.value?.pola_lainnya_uraian ?? ''
    uraianBenturan.value = v.value?.benturan_uraian ?? ''
    catatanItikad.value = props.kasus.itikad_buruk_catatan ?? ''
  },
  { immediate: true },
)

function simpanTeks(kolom: string, nilai: string, lama: string | null | undefined): void {
  if (nilai.trim() === (lama ?? '').trim()) return
  emit('simpan', { [kolom]: nilai.trim() === '' ? null : nilai.trim() })
}

function tandaItikad(nilai: boolean): void {
  emit('simpan', nilai ? { itikad_buruk: 1 } : { itikad_buruk: 0, itikad_buruk_catatan: null })
}

const keadaan = (kolom: string) => (props.galat[kolom] ? 'error' : 'default')
</script>

<template>
  <fieldset class="flex flex-col gap-5" :aria-busy="menyimpan || undefined" data-testid="disiplin-isian-verifikasi">
    <legend class="sr-only">Isian verifikasi</legend>

    <UiRadioGroup
      :model-value="hasil ?? ''"
      :options="OPSI_HASIL"
      label="Hasil verifikasi"
      direction="column"
      required
      :state="keadaan('hasil')"
      :help-text="galat.hasil"
      data-testid="disiplin-v-hasil"
      @update:model-value="pilihHasil"
    />

    <UiRadioGroup
      :model-value="kasus.jalur ?? 'disiplin'"
      :options="OPSI_JALUR"
      label="Jalur penanganan"
      :state="keadaan('jalur')"
      :help-text="galat.jalur ?? DASAR_JALUR"
      data-testid="disiplin-v-jalur"
      @update:model-value="pilih('jalur', $event)"
    />

    <div class="grid gap-4 sm:grid-cols-2">
      <UiSelect
        :model-value="v?.kewenangan ?? ''"
        :options="opsiKewenangan"
        label="Kewenangan menangani"
        placeholder="Pilih kewenangan"
        required
        :disabled="hasil === 'alihkan'"
        :state="keadaan('kewenangan')"
        :help-text="galat.kewenangan ?? (hasil === 'alihkan' ? 'Mengikuti hasil Dialihkan.' : DASAR_KEWENANGAN)"
        data-testid="disiplin-v-kewenangan"
        @update:model-value="pilih('kewenangan', $event)"
      />
      <UiSelect
        :model-value="v?.pola_perkiraan === null || v?.pola_perkiraan === undefined ? '' : String(v.pola_perkiraan)"
        :options="opsiPola"
        label="Perkiraan pola perbuatan"
        placeholder="Belum diperkirakan"
        clearable
        searchable
        :state="keadaan('pola_perkiraan')"
        :help-text="galat.pola_perkiraan"
        data-testid="disiplin-v-pola"
        @update:model-value="emit('simpan', { pola_perkiraan: $event === '' ? null : Number($event) })"
      />
    </div>
    <UiTextarea
      v-if="polaLainnya"
      v-model="uraianPola"
      label="Uraian perbuatan (di luar Tabel 1)"
      :max-chars="MAKS_URAIAN_POLA"
      :rows="2"
      required
      :error="galat.pola_lainnya_uraian"
      :hint="DASAR_POLA_LAINNYA"
      testid="disiplin-v-pola-uraian"
      @blur="simpanTeks('pola_lainnya_uraian', uraianPola, v?.pola_lainnya_uraian)"
    />

    <template v-if="hasil && hasil !== 'lanjut'">
      <div v-if="hasil === 'gabung'" class="rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm" data-testid="disiplin-v-kode-gabung">
        <p class="font-medium text-slate-700">Kode alasan</p>
        <p class="text-slate-900">{{ KODE_GABUNG }}<template v-if="alasanGabung"> — {{ alasanGabung }}</template></p>
        <p class="text-xs text-slate-500">Diisi otomatis untuk hasil Digabung.</p>
      </div>
      <UiSelect
        v-else
        :model-value="v?.kode_alasan ?? ''"
        :options="opsiKodeAlasan"
        label="Kode alasan"
        placeholder="Pilih kode alasan"
        required
        :state="keadaan('kode_alasan')"
        :help-text="galat.kode_alasan"
        data-testid="disiplin-v-kode-alasan"
        @update:model-value="pilih('kode_alasan', $event)"
      />

      <UiTextField
        v-if="hasil === 'alihkan'"
        v-model="tujuan"
        label="Unit/instansi tujuan pengalihan"
        :max-chars="255"
        required
        :state="keadaan('tujuan_pengalihan')"
        :help-text="galat.tujuan_pengalihan"
        data-testid="disiplin-v-tujuan"
        @blur="simpanTeks('tujuan_pengalihan', tujuan, v?.tujuan_pengalihan)"
      />

      <UiSelect
        v-if="hasil === 'gabung'"
        :model-value="kasus.kasus_induk ? String(kasus.kasus_induk.id) : ''"
        :options="opsiInduk"
        label="Kasus induk"
        placeholder="Pilih kasus berjalan lain"
        searchable
        required
        :state="keadaan('id_kasus_induk')"
        :help-text="galat.id_kasus_induk ?? CATATAN_GABUNG"
        data-testid="disiplin-v-induk"
        @update:model-value="emit('simpan', { id_kasus_induk: $event === '' ? null : Number($event) })"
      />
    </template>

    <UiNotice v-if="catatanAnonim" tone="info" data-testid="disiplin-v-itikad-anonim">{{ CATATAN_PELAPOR_ANONIM }}</UiNotice>
    <div v-if="tampilItikad" class="flex flex-col gap-3 rounded-lg border border-slate-200 p-4" data-testid="disiplin-v-itikad">
      <UiCheckbox
        :model-value="kasus.itikad_buruk === true"
        label="Laporan diduga dibuat dengan itikad buruk"
        :invalid="!!galat.itikad_buruk"
        @update:model-value="tandaItikad"
      />
      <p v-if="galat.itikad_buruk" class="text-sm text-red-700" role="alert">{{ galat.itikad_buruk }}</p>
      <UiTextarea
        v-if="kasus.itikad_buruk"
        v-model="catatanItikad"
        label="Bukti dan dasar penilaian"
        required
        hint="Tandai hanya bila ada bukti laporan sengaja memuat keterangan palsu atau direkayasa (SK Sesmen 116/2026 Lampiran huruf C angka 4 huruf d dan f)."
        :max-chars="500"
        :rows="2"
        :error="galat.itikad_buruk_catatan"
        @blur="simpanTeks('itikad_buruk_catatan', catatanItikad, kasus.itikad_buruk_catatan)"
      />
    </div>

    <div class="flex flex-col gap-4 rounded-lg border border-slate-200 p-4" data-testid="disiplin-v-benturan">
      <UiRadioGroup
        :model-value="v?.benturan ?? ''"
        :options="OPSI_BENTURAN"
        label="Ada benturan kepentingan pada pihak yang menangani?"
        required
        :state="keadaan('benturan')"
        :help-text="galat.benturan ?? (v?.benturan ? undefined : 'Wajib dijawab; tidak ada pilihan bawaan.')"
        @update:model-value="pilihBenturan"
      />
      <p class="text-xs text-slate-500" data-testid="disiplin-v-benturan-acuan">{{ DASAR_BENTURAN }}</p>
      <template v-if="v?.benturan === 'ada'">
        <div class="grid gap-4 sm:grid-cols-2">
          <UiSelect
            :model-value="v.benturan_pihak ?? ''"
            :options="OPSI_BENTURAN_PIHAK"
            label="Pihak"
            placeholder="Pilih pihak"
            required
            :state="keadaan('benturan_pihak')"
            :help-text="galat.benturan_pihak"
            @update:model-value="pilih('benturan_pihak', $event)"
          />
          <UiSelect
            :model-value="v.benturan_tindak ?? ''"
            :options="OPSI_BENTURAN_TINDAK"
            label="Tindak lanjut"
            placeholder="Pilih tindak lanjut"
            required
            :state="keadaan('benturan_tindak')"
            :help-text="galat.benturan_tindak"
            @update:model-value="pilih('benturan_tindak', $event)"
          />
        </div>
        <UiTextarea
          v-model="uraianBenturan"
          label="Uraian"
          :max-chars="500"
          :rows="2"
          required
          :error="galat.benturan_uraian"
          @blur="simpanTeks('benturan_uraian', uraianBenturan, v.benturan_uraian)"
        />
      </template>
    </div>
  </fieldset>
</template>
