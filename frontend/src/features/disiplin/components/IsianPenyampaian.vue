<script setup lang="ts">
/**
 * Isian Tahap 6 · Penyampaian (PRD §7.7/§7.8, prototipe v31 `fieldsHtml` t=6). PATCH sebagian lewat `simpan`.
 * - Fase `ba`: tanggal penyampaian, hadir/tidak hadir, tanggal diterima (bila tidak hadir); dokumen D6.1.
 * - Fase `masa`: ringkasan diterima/batas upaya/rencana efektif (CR-266: tenggat "Menunggu putusan" selama upaya belum
 *   diputus); upaya yang dicatat terlapor (`saya/keputusan`) atau PIC (K-7) → putusan, nomor, tanggal, hukuman pengganti
 *   (memperingan/memperberat/mengubah), tanggal berlaku; jenis tanpa upaya → "Tandai tidak ada upaya administratif".
 *   Mencatat pengajuan oleh PIC dan menandai tanpa upaya tidak dapat dibatalkan → ConfirmDialog (AGENTS.md §1.6).
 * - CR-409 (prinsip peringatan, butir G dan I): PIC tetap dapat mencatat pengajuan sesudah batas P07 atau untuk jenis tanpa hak
 *   upaya (dengan peringatan); urutan tanggal tidak dibatasi pemilih tanggal (`min`) — peringatan server di ringkasan panel.
 * - CR-411: "Tandai tidak ada upaya" juga tersedia selama masa upaya berjalan (penyisiran 1, dengan peringatan); pemutus pada baris
 *   upaya dapat disesuaikan PIC sesuai dokumen (asumsi 1 CR-409 diubah); tanggal efektif ditetapkan di dialog selesaikan
 *   (terisi hasil hitungan, dapat diubah dengan alasan — K-58 butir F).
 */
import { computed, ref, watch } from 'vue'

import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import { UiButton, UiNotice, UiSelect, UiTextarea, UiTextField } from '@/shared/ui'

import {
  CATATAN_BA,
  CATATAN_UPAYA_BERJALAN,
  LABEL_PUTUSAN,
  LABEL_TINGKAT,
  MAKS_ALASAN_UPAYA,
  OPSI_HADIR,
  PESAN_TANPA_HAK_UPAYA,
  PUTUSAN_PENGGANTI,
  PUTUSAN_TANPA_BERLAKU,
} from '../constants'
import { formatTanggal, hariBerlaku, hariIniLokal, keadaanMasa, labelJenisUpaya } from '../kasus'
import type { DokumenKasus, JenisHukuman, Kasus, Keputusan, Penyampaian, Putusan, ReferensiDisiplin, Upaya } from '../types'

const props = defineProps<{
  kasus: Kasus
  penyampaian: Penyampaian
  upaya: Upaya | null
  keputusan: Keputusan | null
  dokumen: DokumenKasus[]
  referensi: ReferensiDisiplin | null
  galat: Record<string, string>
  menyimpan: boolean
}>()

const emit = defineEmits<{ simpan: [patch: Record<string, unknown>] }>()

const py = computed(() => props.penyampaian)
const hariIni = hariIniLokal()
const berlaku = computed(() => hariBerlaku(props.kasus.terlapor.jenis_asn))
const keadaan = computed(() => keadaanMasa(py.value, props.upaya))
const banding = computed(() => (props.upaya?.jenis ?? py.value.jenis_upaya) === 'banding')
/** Jenis upaya yang dicatat PIC; jenis tanpa hak upaya dicatat sebagai keberatan (CR-409 [I], sama dengan BE). */
const jenisCatat = computed(() => py.value.jenis_upaya ?? 'keberatan')

/** Prototipe `putOpts()`: banding administratif tanpa putusan Mencabut. */
const opsiPutusan = computed(() =>
  (Object.keys(LABEL_PUTUSAN) as Putusan[]).filter((p) => !(banding.value && p === 'mencabut')).map((p) => ({ value: p, label: LABEL_PUTUSAN[p] })),
)
const putusan = computed(() => props.upaya?.putusan ?? null)
const perluPengganti = computed(() => putusan.value !== null && PUTUSAN_PENGGANTI.includes(putusan.value))
const perluBerlaku = computed(() => putusan.value !== null && !PUTUSAN_TANPA_BERLAKU.includes(putusan.value))

/** Jenis hukuman aktif untuk status terlapor, kecuali jenis semula (prototipe `hukList()`). */
const opsiPengganti = computed(() => {
  const semula = props.upaya?.hukuman_semula?.id ?? props.keputusan?.id_jenis_hukuman ?? null
  const daftar: JenisHukuman[] = (props.referensi?.jenis_hukuman?.[props.kasus.terlapor.jenis_asn] ?? []).filter((j) => j.status === 1 && j.id !== semula)
  return daftar.map((j) => ({ value: String(j.id), label: `${LABEL_TINGKAT[j.tingkat]} — ${j.nama}` }))
})
const penggantiTerpasang = computed(() => (props.upaya?.hukuman_semula ? props.keputusan?.id_jenis_hukuman ?? null : null))

const namaBerkas = (kode: string) => props.dokumen.find((d) => d.kode === kode)?.aktif?.nama_berkas ?? '—'

// Teks
const nomorPutusan = ref('')
const pemutus = ref('')
watch(
  () => [props.upaya?.nomor_putusan, props.upaya?.pemutus],
  () => {
    nomorPutusan.value = props.upaya?.nomor_putusan ?? ''
    pemutus.value = props.upaya?.pemutus ?? ''
  },
  { immediate: true },
)
function simpanPemutus(): void {
  // Pemutus wajib (BE 422 bila kosong); kosong dikembalikan ke nilai tersimpan tanpa mengirim.
  if (pemutus.value.trim() === '') {
    pemutus.value = props.upaya?.pemutus ?? ''
    return
  }
  simpanTeks('upaya_pemutus', pemutus.value, props.upaya?.pemutus)
}
const deskripsiTanpa = computed(() =>
  keadaan.value === 'menunggu'
    ? `Masa ${labelJenisUpaya(py.value.jenis_upaya).toLowerCase()} masih berjalan sampai ${formatTanggal(py.value.batas_upaya)}. Tandai hanya bila terlapor menyatakan tidak mengajukan (sesuai dokumen); upaya yang masuk kemudian dalam batas ditangani lewat koreksi/pemulihan.`
    : 'Keputusan ditandai tanpa upaya administratif; tanggal efektif dapat langsung ditetapkan sesuai rencana.',
)
function simpanTeks(kolom: string, nilai: string, lama: string | null | undefined): void {
  if (nilai.trim() === (lama ?? '').trim()) return
  emit('simpan', { [kolom]: nilai.trim() === '' ? null : nilai.trim() })
}
const tanggal = (kolom: string) => (v: string) => emit('simpan', { [kolom]: v === '' ? null : v })

// PIC mencatat pengajuan (K-7; tanpa pengajuan terlapor) dan tanda tanpa upaya.
const tglPengajuan = ref(hariIni)
const alasanPengajuan = ref('')
const konfirmasiPengajuan = ref(false)
const konfirmasiTanpa = ref(false)
function catatPengajuan(): void {
  konfirmasiPengajuan.value = false
  const patch: Record<string, unknown> = { upaya_tgl_pengajuan: tglPengajuan.value }
  if (alasanPengajuan.value.trim() !== '') patch.upaya_alasan = alasanPengajuan.value.trim()
  emit('simpan', patch)
}
function tandaiTanpa(): void {
  konfirmasiTanpa.value = false
  emit('simpan', { tanpa_upaya: 1 })
}

const st = (kolom: string) => (props.galat[kolom] ? 'error' : 'default')
</script>

<template>
  <fieldset class="flex flex-col gap-5" :aria-busy="menyimpan || undefined" data-testid="disiplin-isian-penyampaian">
    <legend class="sr-only">Isian penyampaian</legend>

    <!-- Fase berita acara -->
    <template v-if="py.fase === 'ba'">
      <dl class="grid gap-x-6 gap-y-2 rounded-lg bg-slate-50 px-4 py-3 text-sm sm:grid-cols-2" data-testid="disiplin-py-ringkas">
        <div>
          <dt class="text-slate-500">Keputusan ditetapkan</dt>
          <dd class="text-slate-900">{{ formatTanggal(keputusan?.tanggal) }}</dd>
        </div>
        <div>
          <dt class="text-slate-500">Berlaku</dt>
          <dd class="text-slate-900">Hari kerja ke-{{ berlaku.hari }} sejak diterima ({{ berlaku.dasar }})</dd>
        </div>
      </dl>
      <div class="grid gap-4 sm:grid-cols-3">
        <UiTextField
          :model-value="py.tgl_penyampaian ?? ''"
          type="date"
          label="Tanggal penyampaian"
          :max="hariIni"
          required
          :state="st('tgl_penyampaian')"
          :help-text="galat.tgl_penyampaian"
          data-testid="disiplin-py-tgl"
          @update:model-value="tanggal('tgl_penyampaian')($event)"
        />
        <UiSelect
          :model-value="py.hadir === null ? '' : py.hadir ? '1' : '0'"
          :options="OPSI_HADIR"
          label="Terlapor hadir?"
          placeholder="Pilih kehadiran"
          required
          :state="st('hadir')"
          :help-text="galat.hadir"
          data-testid="disiplin-py-hadir"
          @update:model-value="emit('simpan', { hadir: $event === '' ? null : Number($event) })"
        />
        <UiTextField
          v-if="py.hadir === false"
          :model-value="py.tgl_diterima ?? ''"
          type="date"
          label="Tanggal diterima terlapor"
          :max="hariIni"
          required
          :state="st('tgl_diterima')"
          :help-text="galat.tgl_diterima ?? 'Dari tanda terima pengiriman'"
          data-testid="disiplin-py-diterima"
          @update:model-value="tanggal('tgl_diterima')($event)"
        />
      </div>
      <p class="text-xs text-slate-500">{{ CATATAN_BA }}</p>
    </template>

    <!-- Fase masa upaya administratif -->
    <template v-else-if="py.fase === 'masa'">
      <dl class="grid gap-x-6 gap-y-2 rounded-lg bg-slate-50 px-4 py-3 text-sm sm:grid-cols-3" data-testid="disiplin-py-masa">
        <div>
          <dt class="text-slate-500">Diterima terlapor</dt>
          <dd class="text-slate-900">{{ formatTanggal(py.tgl_diterima) }}</dd>
        </div>
        <div>
          <dt class="text-slate-500">Batas upaya administratif</dt>
          <dd class="text-slate-900">{{ py.jenis_upaya ? `${formatTanggal(py.batas_upaya)} · ${labelJenisUpaya(py.jenis_upaya).toLowerCase()}` : '—' }}</dd>
        </div>
        <div>
          <dt class="text-slate-500">Rencana berlaku tanpa upaya administratif</dt>
          <dd class="text-slate-900">{{ formatTanggal(py.rencana_efektif) }} · hari kerja ke-{{ berlaku.hari }}</dd>
        </div>
      </dl>

      <template v-if="upaya">
        <div class="flex flex-col gap-3 rounded-lg border border-slate-200 p-4" data-testid="disiplin-py-upaya">
          <p class="text-sm font-medium text-slate-900">
            {{ labelJenisUpaya(upaya.jenis) }} dicatat {{ upaya.dicatat_peran === 'terlapor' ? 'terlapor' : 'PIC Disiplin' }} · PP 79/2021
          </p>
          <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
            <div class="sm:col-span-2">
              <dt class="sr-only">Diajukan kepada</dt>
              <dd>
                <UiTextField
                  v-model="pemutus"
                  label="Diajukan kepada"
                  :max-chars="255"
                  required
                  :state="st('upaya_pemutus')"
                  :help-text="galat.upaya_pemutus ?? 'Sesuaikan dengan pejabat yang dituju pada surat pengajuan bila berbeda.'"
                  data-testid="disiplin-py-pemutus"
                  @blur="simpanPemutus"
                />
              </dd>
            </div>
            <div>
              <dt class="text-slate-500">Tanggal pengajuan</dt>
              <dd class="text-slate-900">{{ formatTanggal(upaya.tgl_pengajuan) }}</dd>
            </div>
            <div>
              <dt class="text-slate-500">Salinan surat (D6.2)</dt>
              <dd class="text-slate-900">{{ namaBerkas('D6.2') }}</dd>
            </div>
            <div>
              <dt class="text-slate-500">Tanda terima (D6.5)</dt>
              <dd class="text-slate-900">{{ namaBerkas('D6.5') }}</dd>
            </div>
            <div v-if="upaya.alasan" class="sm:col-span-2">
              <dt class="text-slate-500">Ringkasan alasan</dt>
              <dd class="whitespace-pre-line text-slate-900">{{ upaya.alasan }}</dd>
            </div>
          </dl>
          <UiNotice v-if="!putusan" tone="info">{{ CATATAN_UPAYA_BERJALAN }}</UiNotice>
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
          <UiSelect
            :model-value="putusan ?? ''"
            :options="opsiPutusan"
            label="Hasil putusan"
            placeholder="Pilih hasil putusan"
            clearable
            required
            :state="st('putusan')"
            :help-text="galat.putusan ?? (banding ? 'PP 79/2021 Ps 16 ayat 1' : 'PP 79/2021 Ps 6 ayat 1 dan Ps 9 ayat 1')"
            data-testid="disiplin-py-putusan"
            @update:model-value="emit('simpan', { putusan: $event === '' ? null : $event })"
          />
          <UiTextField
            v-model="nomorPutusan"
            label="Nomor putusan"
            :max-chars="100"
            required
            :state="st('nomor_putusan')"
            :help-text="galat.nomor_putusan"
            data-testid="disiplin-py-nomor-putusan"
            @blur="simpanTeks('nomor_putusan', nomorPutusan, upaya.nomor_putusan)"
          />
          <UiTextField
            :model-value="upaya.tgl_putusan ?? ''"
            type="date"
            label="Tanggal putusan"
            :max="hariIni"
            required
            :state="st('tgl_putusan')"
            :help-text="galat.tgl_putusan"
            data-testid="disiplin-py-tgl-putusan"
            @update:model-value="tanggal('tgl_putusan')($event)"
          />
        </div>
        <div v-if="perluPengganti || upaya.hukuman_semula" class="grid gap-4 sm:grid-cols-2">
          <div v-if="upaya.hukuman_semula" class="text-sm">
            <p class="text-slate-500">Hukuman semula</p>
            <p class="text-slate-900" data-testid="disiplin-py-semula">{{ upaya.hukuman_semula.nama ?? '—' }}</p>
          </div>
          <UiSelect
            v-if="perluPengganti || penggantiTerpasang"
            :model-value="penggantiTerpasang ? String(penggantiTerpasang) : ''"
            :options="opsiPengganti"
            label="Hukuman pengganti"
            placeholder="Pilih hukuman pengganti"
            searchable
            clearable
            required
            :state="st('id_jenis_hukuman_pengganti')"
            :help-text="galat.id_jenis_hukuman_pengganti ?? 'Masa, pemblokiran, dan dampak keuangan mengikuti hukuman pengganti'"
            data-testid="disiplin-py-pengganti"
            @update:model-value="emit('simpan', { id_jenis_hukuman_pengganti: $event === '' ? null : Number($event) })"
          />
        </div>
        <div v-if="perluBerlaku" class="grid gap-4 sm:grid-cols-2">
          <UiTextField
            :model-value="upaya.tgl_berlaku ?? ''"
            type="date"
            label="Berlaku mulai (sesuai putusan)"
            required
            :state="st('tgl_berlaku')"
            :help-text="galat.tgl_berlaku ?? (banding ? 'Putusan BPASN berlaku sejak ditetapkan (PP 79/2021 Ps 16 ayat 4)' : 'Keputusan yang diajukan keberatan berlaku sesuai putusannya (PP 94/2021 Ps 38 ayat 2)')"
            data-testid="disiplin-py-berlaku"
            @update:model-value="tanggal('tgl_berlaku')($event)"
          />
        </div>
        <UiNotice v-if="putusan === 'tidak_diterima'" tone="info" data-testid="disiplin-py-tidak-diterima">
          Keputusan semula berlaku pada hari kerja ke-{{ berlaku.hari }} sejak diterima ({{ formatTanggal(py.rencana_efektif) }}).
        </UiNotice>
      </template>

      <template v-else-if="keadaan === 'menunggu'">
        <UiNotice tone="info" data-testid="disiplin-py-menunggu">
          Masa {{ labelJenisUpaya(py.jenis_upaya).toLowerCase() }} berjalan sampai {{ formatTanggal(py.batas_upaya) }}. Tanggal efektif sebaiknya
          ditetapkan sesudah masa itu berakhir atau sesudah putusan atas pengajuan dicatat; bila ditetapkan lebih awal sesuai dokumen, tampil
          peringatan dan upaya yang masuk kemudian dalam batas ditangani lewat koreksi/pemulihan.
        </UiNotice>
        <div>
          <UiButton variant="secondary" appearance="outline" :disabled="menyimpan" data-testid="disiplin-py-tanpa-upaya" @click="konfirmasiTanpa = true">
            Tandai tidak ada upaya administratif
          </UiButton>
        </div>
      </template>
      <template v-else-if="keadaan === 'tanpa_upaya'">
        <UiNotice tone="info">Jenis hukuman ini tanpa upaya administratif.</UiNotice>
        <div>
          <UiButton variant="secondary" appearance="outline" :disabled="menyimpan" data-testid="disiplin-py-tanpa-upaya" @click="konfirmasiTanpa = true">
            Tandai tidak ada upaya administratif
          </UiButton>
        </div>
      </template>
      <UiNotice v-else-if="py.tanpa_upaya" tone="info" data-testid="disiplin-py-tanpa-ditandai">Ditandai tanpa upaya administratif.</UiNotice>
      <UiNotice v-else tone="success" data-testid="disiplin-py-masa-lewat">
        Masa {{ labelJenisUpaya(py.jenis_upaya).toLowerCase() }} berakhir {{ formatTanggal(py.batas_upaya) }} tanpa pengajuan. Tanggal efektif
        dapat ditetapkan ({{ formatTanggal(py.rencana_efektif) }}).
      </UiNotice>
      <!-- CR-409 (butir G): PIC dapat mencatat pengajuan juga sesudah batas P07 atau untuk jenis tanpa hak upaya (dengan peringatan). -->
      <div v-if="!upaya && !py.tanpa_upaya" class="contents">
        <div class="flex flex-col gap-3 rounded-lg border border-slate-200 p-4" data-testid="disiplin-py-catat-pic">
          <p class="text-sm font-medium text-slate-900">Catat pengajuan {{ labelJenisUpaya(jenisCatat).toLowerCase() }} oleh PIC</p>
          <p class="text-xs text-slate-500">
            Gunakan bila terlapor menyerahkan pengajuannya langsung kepada Biro SDMO. Terlapor juga dapat mencatatnya sendiri di Keputusan Saya.
          </p>
          <UiNotice v-if="keadaan !== 'menunggu'" tone="warning" data-testid="disiplin-py-catat-luar-ketentuan">
            {{
              keadaan === 'tanpa_upaya'
                ? PESAN_TANPA_HAK_UPAYA
                : `Masa ${labelJenisUpaya(py.jenis_upaya).toLowerCase()} sudah berakhir ${formatTanggal(py.batas_upaya)}. Pengajuan tetap dapat dicatat sesuai dokumen; pemutus dapat menetapkan tidak dapat diterima.`
            }}
          </UiNotice>
          <div class="grid gap-4 sm:grid-cols-2">
            <UiTextField
              v-model="tglPengajuan"
              type="date"
              label="Tanggal pengajuan"
              :max="hariIni"
              required
              :state="st('upaya_tgl_pengajuan')"
              :help-text="galat.upaya_tgl_pengajuan ?? 'Sesuai tanda terima pengajuan'"
              data-testid="disiplin-py-pic-tgl"
            />
          </div>
          <UiTextarea v-model="alasanPengajuan" label="Ringkasan alasan (opsional)" :max-chars="MAKS_ALASAN_UPAYA" :rows="2" testid="disiplin-py-pic-alasan" />
          <div>
            <UiButton variant="secondary" appearance="outline" :disabled="menyimpan || tglPengajuan === ''" data-testid="disiplin-py-pic-catat" @click="konfirmasiPengajuan = true">
              Catat pengajuan
            </UiButton>
          </div>
        </div>
      </div>
    </template>

    <ConfirmDialog
      v-model:open="konfirmasiPengajuan"
      :title="`Catat pengajuan ${labelJenisUpaya(jenisCatat).toLowerCase()}?`"
      :description="`Pengajuan tanggal ${formatTanggal(tglPengajuan)} dicatat dan tidak dapat dihapus. Kasus menunggu putusan; unggah salinan surat (D6.2) dan putusan (D6.3).`"
      confirm-label="Ya, catat"
      @confirm="catatPengajuan"
    />
    <ConfirmDialog
      v-model:open="konfirmasiTanpa"
      title="Tandai tidak ada upaya administratif?"
      :description="deskripsiTanpa"
      confirm-label="Ya, tandai"
      @confirm="tandaiTanpa"
    />
  </fieldset>
</template>
