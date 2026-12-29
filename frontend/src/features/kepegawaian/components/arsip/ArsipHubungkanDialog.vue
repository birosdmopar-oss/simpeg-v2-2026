<script setup lang="ts">
/**
 * Dialog "Hubungkan" arsip yatim (F-10 Tahap 2, MAKE-096; PRD §6.1, F10-28, F10-31, F10-38, AC2-05/06/13): dua langkah
 * dalam satu dialog. (1) Pilih jenis dari `aksi.jenis_hubungkan` (server menyempitkan per aktor; role 2/6/7 praktis hanya
 * Arsip Data Umum / kode 38). (2) Pilih data riwayat dari `GET …/opsi-hubungkan?id_riwayat=` (Disetujui, milik NIP);
 * kode 38 tanpa pilihan data. Lalu `POST …/berkas/{id}/hubungkan`. Pesan 403 (kunci baris Disetujui) / 404 / 422 dari server
 * tampil di dialog. Dialog tidak bisa ditutup selama proses.
 */
import { Link2, X } from 'lucide-vue-next'
import { DialogClose, DialogDescription, DialogOverlay, DialogPortal, DialogTitle } from 'radix-vue'
import { computed, ref, watch } from 'vue'

import { UiButton, UiNotice, UiSelect, UiContentSkeleton } from '@/shared/ui'
import type { SelectOption } from '@/shared/ui'

import { urainGalatAksi } from '../../arsip.galat'
import { ID_ARSIP_DATA_UMUM, type ArsipBerkas, type ArsipJenisHubungkan, type ArsipOpsiRiwayat } from '../../arsip.types'
import { arsipService } from '../../services/arsip.service'
import UiDialogContent from '@/shared/ui/UiDialogContent.vue'
import UiDialogRoot from '@/shared/ui/UiDialogRoot.vue'

const props = defineProps<{
  open: boolean
  nip: string
  item: ArsipBerkas | null
  /**
   * Jenis tujuan yang boleh bagi aktor, berlabel dari server (`aksi.jenis_hubungkan` respons folder). `null` = folder
   * belum / gagal dimuat (beda dari `[]` = memang tidak ada jenis tujuan).
   */
  jenisHubungkan: ArsipJenisHubungkan[] | null
  /** Folder sedang dimuat ulang (tombol "Coba lagi" menampilkan status memuat). */
  memuatJenis?: boolean
  /** Pesan galat memuat folder dari halaman (halaman tertutup modal, jadi ditampilkan di dialog). */
  galatJenis?: string | null
}>()
const emit = defineEmits<{ 'update:open': [value: boolean]; done: [pesan: string]; basi: []; muatUlang: [] }>()

const jenis = ref<string>('')
const entri = ref<string>('')
const opsi = ref<ArsipOpsiRiwayat[]>([])
const memuatOpsi = ref(false)
const busy = ref(false)
const galat = ref('')

const kode = computed(() => (jenis.value === '' ? null : Number(jenis.value)))
const tanpaPilihanData = computed(() => kode.value === ID_ARSIP_DATA_UMUM)

const opsiJenis = computed<SelectOption[]>(() =>
  (props.jenisHubungkan ?? []).map((j) => ({ value: String(j.id_jenis_rwy), label: j.label })),
)
const opsiEntri = computed<SelectOption[]>(() => opsi.value.map((o) => ({ value: o.id_entri, label: o.ringkasan_riwayat })))

const bisaKirim = computed(() => kode.value !== null && !memuatOpsi.value && (tanpaPilihanData.value || entri.value !== ''))

watch(
  () => [props.open, props.item?.id_attachment] as const,
  ([terbuka]) => {
    if (!terbuka) return
    jenis.value = ''
    entri.value = ''
    opsi.value = []
    galat.value = ''
  },
  { immediate: true },
)

let permintaan = 0
/** Muat opsi data riwayat untuk satu jenis. `pertahankanGalat` = jangan hapus pesan galat yang sedang tampil (mis. 404 tujuan). */
async function muatOpsi(nilai: string, pertahankanGalat = false): Promise<void> {
  const ini = ++permintaan
  entri.value = ''
  opsi.value = []
  if (!pertahankanGalat) galat.value = ''
  if (nilai === '' || Number(nilai) === ID_ARSIP_DATA_UMUM) {
    memuatOpsi.value = false
    return
  }
  memuatOpsi.value = true
  try {
    const hasil = await arsipService.opsiHubungkan(props.nip, Number(nilai))
    if (ini !== permintaan) return
    opsi.value = hasil.items
  } catch (error) {
    if (ini !== permintaan) return
    const g = urainGalatAksi(error, ['id_riwayat'])
    galat.value = g.kolom.id_riwayat ?? (g.umum || 'Data riwayat tidak dapat dimuat.')
  } finally {
    if (ini === permintaan) memuatOpsi.value = false
  }
}
watch(jenis, (nilai) => void muatOpsi(nilai))

async function hubungkan(): Promise<void> {
  const item = props.item
  if (!item || kode.value === null || !bisaKirim.value || busy.value) return
  busy.value = true
  galat.value = ''
  try {
    await arsipService.hubungkan(props.nip, item.id_attachment, tanpaPilihanData.value ? { id_riwayat: kode.value } : { id_riwayat: kode.value, id_entri: entri.value })
    emit('update:open', false)
    emit('done', 'Arsip dihubungkan.')
  } catch (error) {
    const hasil = urainGalatAksi(error, ['id_attachment', 'id_riwayat', 'id_entri'])
    galat.value = hasil.kolom.id_attachment ?? hasil.kolom.id_riwayat ?? hasil.kolom.id_entri ?? hasil.umum
    if (hasil.basi) emit('basi')
    // Tujuan sudah tidak ada / tidak lagi Disetujui: opsi dimuat ulang (entri lama dikosongkan), pesan 404 dipertahankan.
    if (error !== null && typeof error === 'object' && (error as { status?: number }).status === 404 && !tanpaPilihanData.value) {
      busy.value = false
      await muatOpsi(jenis.value, true)
    }
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <UiDialogRoot v-slot="{ tutup: mintaTutup }" :tahan="busy" :open="open" @update:open="(v) => !busy && emit('update:open', v)">
    <DialogPortal>
      <DialogOverlay class="fixed inset-0 z-40 bg-slate-900/20 backdrop-blur-[6px]" />
      <UiDialogContent
        class="fixed left-1/2 top-1/2 z-50 w-[calc(100%-2rem)] max-w-lg -translate-x-1/2 -translate-y-1/2 rounded-v5-xl border border-white/75 bg-white p-6 shadow-v5-glass-thick focus:outline-none"
        data-testid="arsip-hubungkan-dialog"
      >
        <div class="mb-4 flex items-start justify-between gap-3">
          <div>
            <DialogTitle class="text-[1.375rem] font-semibold leading-[1.875rem] tracking-[-0.3px] text-v5-text">Hubungkan Arsip</DialogTitle>
            <DialogDescription class="text-[0.8125rem] leading-5 text-v5-text-muted">{{ item?.nama_arsip }}</DialogDescription>
          </div>
          <DialogClose :disabled="busy" class="-mr-1 grid h-9 w-9 shrink-0 place-items-center rounded-full text-v5-text-muted transition hover:bg-[rgb(29_29_31/0.05)] hover:text-v5-text focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2 disabled:opacity-50" aria-label="Tutup">
            <X class="h-5 w-5" aria-hidden="true" />
          </DialogClose>
        </div>

        <form class="space-y-4" novalidate @submit.prevent="hubungkan">
          <UiNotice v-if="jenisHubungkan === null" tone="danger" data-testid="arsip-hubungkan-gagal-muat">
            <span>Daftar jenis riwayat belum dapat dimuat.</span>
            <span v-if="galatJenis" class="ml-1" data-testid="arsip-hubungkan-galat-jenis">{{ galatJenis }}</span>
            <UiButton size="sm" appearance="outline" class="ml-3" :loading="memuatJenis" data-testid="arsip-hubungkan-coba-lagi" @click="emit('muatUlang')">Coba lagi</UiButton>
          </UiNotice>
          <UiNotice v-else-if="jenisHubungkan.length === 0" tone="warning" data-testid="arsip-hubungkan-tanpa-jenis">
            Tidak ada jenis riwayat tujuan yang tersedia untuk Anda.
          </UiNotice>
          <UiSelect v-model="jenis" label="Jenis Riwayat" placeholder="Pilih jenis riwayat" required :disabled="busy" :options="opsiJenis" data-testid="arsip-hubungkan-jenis" />

          <template v-if="kode !== null && !tanpaPilihanData">
            <UiContentSkeleton v-if="memuatOpsi" varian="baris" label="Memuat data riwayat" data-testid="arsip-hubungkan-memuat" />
            <p v-else-if="opsi.length === 0 && !galat" class="text-[0.8125rem] leading-5 text-v5-text-muted" data-testid="arsip-hubungkan-kosong">
              Tidak ada data riwayat berstatus Disetujui untuk jenis ini.
            </p>
            <UiSelect v-else-if="opsi.length > 0" v-model="entri" label="Data Riwayat" placeholder="Pilih data riwayat" required :disabled="busy" :options="opsiEntri" data-testid="arsip-hubungkan-entri" />
          </template>
          <p v-else-if="tanpaPilihanData" class="text-[0.8125rem] leading-5 text-v5-text-muted" data-testid="arsip-hubungkan-tanpa-data">Arsip Data Umum tidak memerlukan pilihan data riwayat.</p>

          <UiNotice v-if="galat" tone="danger" data-testid="arsip-hubungkan-galat">{{ galat }}</UiNotice>

          <div class="-mx-6 -mb-6 !mt-6 flex justify-end gap-2 border-t border-v5-border-subtle px-6 py-4">
            <UiButton variant="secondary" :disabled="busy" @click="mintaTutup">Batal</UiButton>
            <UiButton type="submit" :loading="busy" :disabled="!bisaKirim" data-testid="arsip-hubungkan-simpan">
              <template #icon-left><Link2 class="h-4 w-4" aria-hidden="true" /></template>
              Hubungkan
            </UiButton>
          </div>
        </form>
      </UiDialogContent>
    </DialogPortal>
  </UiDialogRoot>
</template>
