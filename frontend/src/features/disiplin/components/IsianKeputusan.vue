<script setup lang="ts">
/**
 * Isian Tahap 5 · Keputusan (PRD §7.6, prototipe v28 `fieldsHtml` t=5 + `itikadHtml`). PATCH sebagian lewat `simpan`.
 * - Jenis hukuman disaring status terlapor (`referensi.jenis_hukuman[jenis_asn]`, aktif saja; AC-D06.2) + info otomatis dasar,
 *   masa, dampak keuangan, pemblokiran, upaya administratif; kelompok `ditunda` diberi peringatan "Belum berlaku".
 * - Penandatangan sebenarnya Plt/Plh/pejabat definitif lain (DBV-504/512, K-43 6a; opsional, berpasangan; definitif tanpa
 *   peringatan SE BKN, CR-412). K-44 (CR-409, diputuskan Sahisnu 28-12-2026):
 *   Plt/Plh + hukuman sedang/berat = PERINGATAN di bawah kolom ini (`kelengkapan.peringatan`), tidak menahan selesaikan.
 * - Hasil tidak terbukti: catatan pemulihan + penanda itikad buruk (pelapor pegawai/manual bernama saja, K-31; catatan wajib, K-43).
 */
import { computed, ref, watch } from 'vue'

import { UiCheckbox, UiNotice, UiRadioGroup, UiSelect, UiTextarea, UiTextField } from '@/shared/ui'

import {
  CATATAN_DITUNDA,
  CATATAN_ITIKAD,
  CATATAN_PELAPOR_ANONIM,
  CATATAN_PENANDATANGAN,
  CATATAN_TIDAK_TERBUKTI,
  LABEL_TINGKAT,
  LABEL_UPAYA,
  OPSI_BERDAMPAK_KEUANGAN,
  OPSI_HASIL_KEPUTUSAN,
  OPSI_SEBAGAI,
  PESAN_PLT,
} from '../constants'
import { hariBerlaku, hariIniLokal, jalurBerikutnya, melanggarPlt } from '../kasus'
import type { JenisHukuman, Kasus, Keputusan, ReferensiDisiplin } from '../types'

const props = defineProps<{
  kasus: Kasus
  keputusan: Keputusan | null
  referensi: ReferensiDisiplin | null
  galat: Record<string, string>
  /** CR-409: peringatan server per kolom (tidak menahan selesaikan). */
  peringatan?: Record<string, string>
  menyimpan: boolean
}>()

const emit = defineEmits<{ simpan: [patch: Record<string, unknown>] }>()

const kp = computed(() => props.keputusan)
const hasil = computed(() => kp.value?.hasil ?? null)
const pppk = computed(() => props.kasus.terlapor.jenis_asn === 'PPPK')
const hariIni = hariIniLokal()

/** AC-D06.2: hanya jenis aktif untuk status terlapor (PNS termasuk CPNS; PPPK). */
const daftarJenis = computed<JenisHukuman[]>(() =>
  (props.referensi?.jenis_hukuman?.[props.kasus.terlapor.jenis_asn] ?? []).filter((j) => j.status === 1),
)
const opsiJenis = computed(() => daftarJenis.value.map((j) => ({ value: String(j.id), label: `${LABEL_TINGKAT[j.tingkat]} — ${j.nama}` })))
const jenis = computed(() => daftarJenis.value.find((j) => j.id === kp.value?.id_jenis_hukuman) ?? null)
const bantuJenis = computed(() =>
  pppk.value ? 'Daftar untuk PPPK (Permenparekraf 10/2024 Ps 7)' : 'Daftar untuk PNS/CPNS (PP 94/2021; hukuman sedang sementara mengikuti PP 53/2010)',
)
const infoJenis = computed(() => {
  const j = jenis.value
  if (!j) return ''
  const blokir = [j.blokir_kgb_pangkat ? 'KGB dan kenaikan pangkat' : '', j.blokir_promosi ? 'promosi/mutasi' : ''].filter(Boolean).join(', ')
  return [
    j.dasar,
    `masa ${j.masa_bulan ? `${j.masa_bulan} bulan` : '—'}`,
    `dampak keuangan: ${berdampak.value ? (kp.value?.dampak_keuangan ?? 'ada') : 'tidak ada'}`,
    `pemblokiran: ${blokir || 'tidak ada'}`,
    `upaya administratif: ${LABEL_UPAYA[j.upaya] ?? j.upaya}`,
  ].join(' · ')
})
const berlaku = computed(() => hariBerlaku(props.kasus.terlapor.jenis_asn))
/** CR-410 (butir E): isian per kasus "Berdampak keuangan?" (terisi dari jenis, dapat diubah PIC) menentukan Tahap 8. */
const berdampak = computed(() => kp.value?.berdampak_keuangan === 'ya')
const jalur = computed(() => jalurBerikutnya(hasil.value, berdampak.value))

// K-44 (CR-409): Plt/Plh + sedang/berat = peringatan (server `kelengkapan.peringatan`; petunjuk klien sebelum PATCH kembali).
const pltDilarang = computed(() => melanggarPlt(kp.value?.penandatangan_sebagai, hasil.value, jenis.value))
const galatSebagai = computed(() => props.galat.penandatangan_sebagai)
const peringatanSebagai = computed(() => props.peringatan?.penandatangan_sebagai ?? (pltDilarang.value ? PESAN_PLT : undefined))

const tampilItikad = computed(() => hasil.value === 'tidak_terbukti' && props.kasus.pelapor_jenis !== 'anonim')
/** CR-269 (v31 `itkFields`): pelapor anonim → catatan pengganti isian itikad buruk. */
const catatanAnonim = computed(() => hasil.value === 'tidak_terbukti' && props.kasus.pelapor_jenis === 'anonim')

function pilihHasil(nilai: string): void {
  const patch: Record<string, unknown> = { hasil: nilai }
  if (nilai !== 'tidak_terbukti' && props.kasus.itikad_buruk) Object.assign(patch, { itikad_buruk: 0, itikad_buruk_catatan: null })
  emit('simpan', patch)
}

function pilihJenis(nilai: string): void {
  // Tanpa `dampak_keuangan`: server mengisinya ulang dari jenis (dkText); tetap dapat disesuaikan sesudahnya.
  emit('simpan', { id_jenis_hukuman: nilai === '' ? null : Number(nilai) })
}

const nomor = ref('')
const pelanggaran = ref('')
const dampak = ref('')
const penandatangan = ref('')
const catatanItikad = ref('')
watch(
  () => [kp.value?.nomor, kp.value?.pelanggaran, kp.value?.dampak_keuangan, kp.value?.penandatangan, props.kasus.itikad_buruk_catatan],
  () => {
    nomor.value = kp.value?.nomor ?? ''
    pelanggaran.value = kp.value?.pelanggaran ?? ''
    dampak.value = kp.value?.dampak_keuangan ?? ''
    penandatangan.value = kp.value?.penandatangan ?? ''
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
  <fieldset class="flex flex-col gap-5" :aria-busy="menyimpan || undefined" data-testid="disiplin-isian-keputusan">
    <legend class="sr-only">Isian keputusan</legend>

    <dl class="grid gap-x-6 gap-y-2 rounded-lg bg-slate-50 px-4 py-3 text-sm sm:grid-cols-2" data-testid="disiplin-k-pejabat">
      <div>
        <dt class="text-slate-500">Pejabat penetap (dari Tahap 4)</dt>
        <dd class="text-slate-900">{{ kp?.pejabat_penetap ?? '—' }}</dd>
      </div>
      <div>
        <dt class="text-slate-500">Pemutus keberatan</dt>
        <dd class="text-slate-900">{{ kp?.pemutus_keberatan ?? '—' }}</dd>
      </div>
    </dl>

    <div class="grid gap-4 sm:grid-cols-3">
      <UiTextField
        v-model="nomor"
        label="Nomor keputusan"
        :max-chars="100"
        required
        :state="keadaan('nomor')"
        :help-text="galat.nomor"
        data-testid="disiplin-k-nomor"
        @blur="simpanTeks('nomor', nomor, kp?.nomor)"
      />
      <UiTextField
        :model-value="kp?.tanggal ?? ''"
        type="date"
        label="Tanggal ditetapkan"
        :max="hariIni"
        required
        :state="keadaan('tanggal')"
        :help-text="galat.tanggal ?? 'Tanggal pada dokumen'"
        data-testid="disiplin-k-tanggal"
        @update:model-value="emit('simpan', { tanggal: $event === '' ? null : $event })"
      />
      <UiRadioGroup
        :model-value="hasil ?? ''"
        :options="OPSI_HASIL_KEPUTUSAN"
        label="Hasil"
        direction="column"
        required
        :state="keadaan('hasil')"
        :help-text="galat.hasil"
        data-testid="disiplin-k-hasil"
        @update:model-value="pilihHasil"
      />
    </div>

    <template v-if="hasil === 'terbukti'">
      <div class="grid gap-4 sm:grid-cols-2">
        <UiSelect
          :model-value="kp?.id_jenis_hukuman ? String(kp.id_jenis_hukuman) : ''"
          :options="opsiJenis"
          label="Jenis hukuman"
          placeholder="Pilih jenis hukuman"
          searchable
          required
          :state="keadaan('id_jenis_hukuman')"
          :help-text="galat.id_jenis_hukuman ?? bantuJenis"
          data-testid="disiplin-k-jenis"
          @update:model-value="pilihJenis"
        />
        <UiRadioGroup
          :model-value="kp?.berdampak_keuangan ?? ''"
          :options="OPSI_BERDAMPAK_KEUANGAN"
          label="Berdampak keuangan?"
          required
          :state="keadaan('berdampak_keuangan')"
          :help-text="galat.berdampak_keuangan ?? 'Terisi dari tabel jenis hukuman; dapat disesuaikan'"
          data-testid="disiplin-k-berdampak"
          @update:model-value="emit('simpan', { berdampak_keuangan: $event })"
        />
      </div>
      <UiTextField
        v-if="berdampak"
        v-model="dampak"
        label="Dampak keuangan"
        :max-chars="500"
        required
        :state="keadaan('dampak_keuangan')"
        :help-text="galat.dampak_keuangan ?? 'Uraian dampak sesuai keputusan; terisi dari tabel jenis hukuman bila ada'"
        data-testid="disiplin-k-dampak"
        @blur="simpanTeks('dampak_keuangan', dampak, kp?.dampak_keuangan)"
      />
      <UiNotice v-if="jenis" tone="info" title="Otomatis dari tabel Jenis Hukuman" data-testid="disiplin-k-info-jenis">{{ infoJenis }}</UiNotice>
      <UiNotice v-if="jenis?.kelompok === 'ditunda'" tone="warning" data-testid="disiplin-k-ditunda">{{ CATATAN_DITUNDA }}</UiNotice>
      <UiTextarea
        v-model="pelanggaran"
        label="Pelanggaran yang dilakukan (sesuai diktum keputusan)"
        :hint="pppk ? 'Wajib dicantumkan dalam keputusan' : 'Wajib dicantumkan dalam keputusan (PP 94/2021 Ps 33 ayat 2)'"
        placeholder="Pasal, ayat, dan huruf yang dilanggar"
        :max-chars="5000"
        :rows="3"
        required
        :error="galat.pelanggaran"
        testid="disiplin-k-pelanggaran"
        @blur="simpanTeks('pelanggaran', pelanggaran, kp?.pelanggaran)"
      />
      <UiNotice tone="info" data-testid="disiplin-k-berlaku">
        Keputusan berlaku pada hari kerja ke-{{ berlaku.hari }} sejak diterima terlapor ({{ berlaku.dasar }}). Tanggalnya dihitung otomatis di
        Tahap 6.
      </UiNotice>
    </template>
    <template v-else-if="hasil === 'tidak_terbukti'">
      <UiNotice tone="info" data-testid="disiplin-k-tidak-terbukti">{{ CATATAN_TIDAK_TERBUKTI }}</UiNotice>
      <UiNotice v-if="catatanAnonim" tone="info" data-testid="disiplin-k-itikad-anonim">{{ CATATAN_PELAPOR_ANONIM }}</UiNotice>
      <div v-if="tampilItikad" class="flex flex-col gap-3 rounded-lg border border-slate-200 p-4" data-testid="disiplin-k-itikad">
        <UiCheckbox
          :model-value="kasus.itikad_buruk === true"
          label="Laporan diduga dibuat dengan itikad buruk"
          :invalid="!!galat.itikad_buruk"
          @update:model-value="tandaItikad"
        />
        <p class="text-xs text-slate-500">{{ CATATAN_ITIKAD }}</p>
        <p v-if="galat.itikad_buruk" class="text-sm text-red-700" role="alert">{{ galat.itikad_buruk }}</p>
        <UiTextarea
          v-if="kasus.itikad_buruk"
          v-model="catatanItikad"
          label="Bukti dan dasar penilaian"
          required
          :max-chars="500"
          :rows="2"
          :error="galat.itikad_buruk_catatan"
          testid="disiplin-k-itikad-catatan"
          @blur="simpanTeks('itikad_buruk_catatan', catatanItikad, kasus.itikad_buruk_catatan)"
        />
      </div>
    </template>

    <div class="flex flex-col gap-3 rounded-lg border border-slate-200 p-4" data-testid="disiplin-k-penandatangan">
      <p class="text-sm font-medium text-slate-900">Penandatangan sebenarnya (opsional)</p>
      <p class="text-xs text-slate-500">{{ CATATAN_PENANDATANGAN }}</p>
      <div class="grid gap-4 sm:grid-cols-2">
        <UiTextField
          v-model="penandatangan"
          label="Nama dan jabatan penandatangan"
          :max-chars="150"
          :state="keadaan('penandatangan')"
          :help-text="galat.penandatangan"
          data-testid="disiplin-k-ttd-nama"
          @blur="simpanTeks('penandatangan', penandatangan, kp?.penandatangan)"
        />
        <UiSelect
          :model-value="kp?.penandatangan_sebagai ?? ''"
          :options="OPSI_SEBAGAI"
          label="Menandatangani sebagai"
          placeholder="Tidak ada (pejabat penetap)"
          clearable
          :state="galatSebagai ? 'error' : 'default'"
          :help-text="galatSebagai"
          data-testid="disiplin-k-ttd-sebagai"
          @update:model-value="emit('simpan', { penandatangan_sebagai: $event === '' ? null : $event })"
        />
      </div>
      <UiNotice v-if="peringatanSebagai && !galatSebagai" tone="warning" data-testid="disiplin-k-ttd-peringatan">
        {{ peringatanSebagai }} Keputusan tetap dapat dicatat sesuai dokumen; bila SK kemudian dibatalkan, tempuh koreksi/pemulihan.
      </UiNotice>
    </div>

    <UiNotice tone="info" data-testid="disiplin-k-jalur">Jalur berikutnya: {{ jalur }}</UiNotice>
  </fieldset>
</template>
