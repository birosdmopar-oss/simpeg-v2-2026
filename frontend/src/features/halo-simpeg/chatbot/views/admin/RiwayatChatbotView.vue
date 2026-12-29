<script setup lang="ts">
/**
 * Chatbot Manager → Riwayat (role 1; PRD Fase 8 v1.1 §7.10.5, F8-42; `dev:V/list_log.php:11-43`): Waktu (WIB), Pesan pengguna,
 * QnA teratas ("(Tidak ada kecocokan)" bila kosong), Skor, Status ("Cocok"/"Fallback"), Feedback (ikon + teks pembaca layar).
 * Paginasi dan filter (rentang tanggal WIB inklusif, status cocok, feedback) di server; tanpa aksi baris dan tanpa ekspor.
 * Pesan pengguna selalu teks ter-escape (A12, AC-E10.18).
 * CR-371: tanpa frame Figma, mengikuti pola V5 CR-367.
 */
import { RotateCcw, RotateCw, ThumbsDown, ThumbsUp } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import { formatApiDateTime } from '@/shared/utils/dateTime'
import { UiBadge, UiButton, UiCard, UiNotice, UiPagination, UiSelect, UiTextField, type SelectOption, UiStateMessage, UiTableSkeleton, tipeStateGalat } from '@/shared/ui'
import { galatPerKolom } from '@/shared/utils/galatKolom'

import { JUDUL_HALAMAN_CLASS, SUB_JUDUL_CLASS, TABEL_CLASS, TD_CLASS as TD, TH_CLASS as TH } from '../../../tampilan'
import { statistikChatbotService } from '../../services/chatbot.service'
import type { FilterRiwayat, NilaiFeedback, RiwayatRow } from '../../types'

const PER_PAGE = 25
const OPSI_COCOK: SelectOption[] = [
  { value: '1', label: 'Cocok' },
  { value: '0', label: 'Fallback' },
]
const OPSI_FEEDBACK: SelectOption[] = [
  { value: '1', label: 'Membantu' },
  { value: '-1', label: 'Tidak membantu' },
  { value: '0', label: 'Belum dinilai' },
]
const WIB: Intl.DateTimeFormatOptions = { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Jakarta' }

const items = ref<RiwayatRow[]>([])
const total = ref(0)
const page = ref(1)
const dari = ref('')
const sampai = ref('')
const cocok = ref('')
const feedback = ref('')
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const memuat = ref(true)
/** CR-267: true hanya sesudah respons daftar berhasil; teks kosong tidak tampil sebelum muat/sesudah galat. */
const dimuat = ref(false)
const failure = ref('')
const jenisGalat = ref<'offline' | 'error'>('error')
/** CR-371: galat memuat daftar tampil di area tabel dengan "Coba lagi"; galat lain (ekspor, pilihan filter) tetap di atas kartu. */
const gagalMuat = computed(() => failure.value !== '' && !memuat.value && !dimuat.value)
const menyaring = computed(() => [dari, sampai, cocok, feedback].some((f) => f.value !== ''))
const fieldErrors = ref<Record<string, string>>({})

const waktu = (v: string): string => formatApiDateTime(v, WIB) ?? v
const skor = (n: number): string => n.toLocaleString('id-ID', { minimumFractionDigits: 4, maximumFractionDigits: 4 })
const nomor = (i: number): number => (page.value - 1) * PER_PAGE + i + 1

function filter(): FilterRiwayat {
  return {
    page: page.value,
    per_page: PER_PAGE,
    dari: dari.value || undefined,
    sampai: sampai.value || undefined,
    cocok: cocok.value === '' ? undefined : (Number(cocok.value) as 0 | 1),
    feedback: feedback.value === '' ? undefined : (Number(feedback.value) as NilaiFeedback | 0),
  }
}

/** Penjaga urutan (pola FaqView `searchSeq`, M-3): hanya respons permintaan terakhir yang ditulis. */
let urutanMuat = 0

async function muat(): Promise<void> {
  const n = ++urutanMuat
  memuat.value = true
  failure.value = ''
  fieldErrors.value = {}
  try {
    const r = await statistikChatbotService.riwayat(filter())
    if (n !== urutanMuat) return
    items.value = r.items
    total.value = r.total
    dimuat.value = true
  } catch (e) {
    if (n !== urutanMuat) return
    jenisGalat.value = tipeStateGalat(e)
    dimuat.value = false
    items.value = []
    total.value = 0
    if (isApiError(e) && e.status === 422) fieldErrors.value = galatPerKolom(e)
    failure.value = isApiError(e) ? e.message : 'Gagal memuat riwayat chat.'
  } finally {
    if (n === urutanMuat) memuat.value = false
  }
}

watch([dari, sampai, cocok, feedback], () => {
  page.value = 1
  void muat()
})
watch(page, () => void muat())

/**
 * CR-212 R2 (N1): kotak tanggal dipasang ulang saat Atur ulang — teks tanggal tidak sah (model sudah '') tidak tertinggal,
 * karena '' → '' tidak terlihat sebagai perubahan nilai oleh picker.
 */
const kunciTanggal = ref(0)

function reset(): void {
  kunciTanggal.value += 1
  dari.value = ''
  sampai.value = ''
  cocok.value = ''
  feedback.value = ''
}

onMounted(() => void muat())
</script>

<template>
  <section class="page-fill flex flex-col gap-4" data-testid="chatbot-riwayat-page">
    <div>
      <h1 :class="JUDUL_HALAMAN_CLASS">Riwayat Chat</h1>
      <p :class="SUB_JUDUL_CLASS">Chatbot Manager · log percakapan anonim Vanya (waktu WIB)</p>
    </div>

    <UiNotice v-if="failure && !gagalMuat" tone="danger"><span role="alert">{{ failure }}</span></UiNotice>

    <UiCard title="Log Chat" glass flush fill>
      <div class="baris-filter flex flex-wrap gap-3 border-t border-v5-border-subtle px-5 py-4">
        <UiTextField
          :key="`dari-${kunciTanggal}`"
          v-model="dari"
          type="date"
          label="Dari"
          class="w-full sm:w-44"
          :max="sampai || undefined"
          :state="fieldErrors.dari ? 'error' : 'default'"
          :help-text="fieldErrors.dari"
          data-testid="chatbot-riwayat-dari"
        />
        <UiTextField
          :key="`sampai-${kunciTanggal}`"
          v-model="sampai"
          type="date"
          label="Sampai"
          class="w-full sm:w-44"
          :min="dari || undefined"
          :state="fieldErrors.sampai ? 'error' : 'default'"
          :help-text="fieldErrors.sampai"
          data-testid="chatbot-riwayat-sampai"
        />
        <UiSelect v-model="cocok" :options="OPSI_COCOK" clearable placeholder="Semua status" aria-label="Filter status cocok" class="w-full sm:w-40" />
        <UiSelect v-model="feedback" :options="OPSI_FEEDBACK" clearable placeholder="Semua feedback" aria-label="Filter feedback" class="w-full sm:w-44" />
        <UiButton variant="secondary" data-testid="chatbot-riwayat-reset" @click="reset"><RotateCcw class="h-4 w-4" aria-hidden="true" /> Atur ulang</UiButton>
      </div>
      <div v-if="gagalMuat" class="table-fill px-5 pb-4" data-testid="chatbot-riwayat-galat">
        <UiStateMessage :type="jenisGalat" :description="failure">
          <template #actions>
            <UiButton variant="secondary" data-testid="chatbot-riwayat-coba-lagi" @click="muat"><RotateCw class="h-4 w-4" aria-hidden="true" /> Coba lagi</UiButton>
          </template>
        </UiStateMessage>
      </div>
      <div v-else class="table-fill scrollbar-slim overflow-x-auto px-5 pb-4">
        <table :class="TABEL_CLASS">
          <thead class="text-left">
            <tr>
              <th :class="[TH, 'w-14']">No</th>
              <th :class="TH">Waktu</th>
              <th :class="TH">Pesan pengguna</th>
              <th :class="TH">QnA teratas</th>
              <th :class="[TH, 'text-right']">Skor</th>
              <th :class="TH">Status</th>
              <th :class="TH">Feedback</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-v5-border-subtle">
            <tr v-if="memuat">
              <td colspan="7" class="p-0"><UiTableSkeleton :rows="6" :cols="7" /></td>
            </tr>
            <!-- CR-267: kosong hanya sesudah respons berhasil. -->
            <tr v-else-if="dimuat && items.length === 0">
              <td colspan="7" class="p-0">
                <UiStateMessage
                  :type="menyaring ? 'no-result' : 'no-data'"
                  :title="menyaring ? 'Belum ada riwayat yang cocok.' : 'Belum ada riwayat chat.'"
                  :description="menyaring ? 'Ubah rentang tanggal atau filter, lalu coba lagi.' : ''"
                />
              </td>
            </tr>
            <tr v-for="(row, i) in items" v-else :key="row.id_log" class="align-top hover:bg-white/60" :data-testid="`chatbot-riwayat-row-${row.id_log}`">
              <td :class="[TD, 'text-v5-text-secondary']">{{ nomor(i) }}</td>
              <td :class="[TD, 'whitespace-nowrap text-v5-text-secondary']" data-kolom="waktu">{{ waktu(row.waktu) }}</td>
              <td :class="[TD, 'max-w-sm whitespace-pre-wrap break-words text-v5-text']" data-kolom="pesan">{{ row.pesan_user }}</td>
              <td :class="[TD, 'max-w-sm text-v5-text-secondary']">
                <span v-if="row.pertanyaan_teratas">{{ row.pertanyaan_teratas }}</span>
                <span v-else class="text-v5-text-muted">(Tidak ada kecocokan)</span>
              </td>
              <td :class="[TD, 'text-right tabular-nums']">{{ skor(row.skor) }}</td>
              <td :class="TD">
                <UiBadge :tone="row.cocok ? 'success' : 'warning'" dot>{{ row.cocok ? 'Cocok' : 'Fallback' }}</UiBadge>
              </td>
              <td :class="TD" data-kolom="feedback">
                <span v-if="row.feedback === 1" class="inline-flex items-center gap-1 text-success-strong"><ThumbsUp class="h-4 w-4" aria-hidden="true" /><span class="sr-only">Membantu</span></span>
                <span v-else-if="row.feedback === -1" class="inline-flex items-center gap-1 text-danger-strong"><ThumbsDown class="h-4 w-4" aria-hidden="true" /><span class="sr-only">Tidak membantu</span></span>
                <span v-else class="text-v5-text-muted">—<span class="sr-only">Belum dinilai</span></span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-if="total > PER_PAGE" class="border-t border-v5-border-subtle px-5 py-4"><UiPagination v-model:page="page" :per-page="PER_PAGE" :total="total" /></div>
    </UiCard>
  </section>
</template>
