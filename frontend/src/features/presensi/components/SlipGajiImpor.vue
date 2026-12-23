<script setup lang="ts">
/**
 * Tab Impor Kelola Slip Gaji (D-10, PRD 5A §7.2, §7.8.1, AC-FE.2) [K `admin_import.php`]: Langkah 1 unggah berkas
 * .xlsx/.xls + filter periode opsional (bulan & tahun sekaligus) → Langkah 2 tabel pratinjau (status per baris dari
 * server: Valid / Duplikat / Galat; baris galat ditandai warna + daftar pesan; ringkasan) + kotak centang "Timpa data
 * yang sudah ada" (bawaan dari server, tercentang, F5-5) → "Simpan ke Database" lewat `ConfirmDialog` → hasil commit.
 * Validasi impor seluruhnya di server (ADR-025); 409 (data berubah oleh proses lain) ditampilkan dengan ajakan unggah ulang.
 *
 * CR-186: server menghapus token pratinjau untuk SEMUA hasil commit sesudah pratinjau dimuat (PRD 5A AC-D10.7), jadi
 * sesudah commit gagal 404/409/410/422/≥500 tombol Simpan tidak ditawarkan lagi (klik berikutnya pasti 404); Batal
 * tetap ada untuk unggah ulang. 500 ber-envelope menampilkan pesan server. Jawaban ≥500 tanpa envelope backend (mis.
 * 502/504 dari proxy) tidak boleh mengklaim "tidak ada data yang disimpan": commit mungkin sudah sukses, jadi admin
 * diminta memeriksa data slip dulu. 401 (interceptor), 403, dan galat jaringan (status null) mempertahankan pratinjau.
 */
import { Upload } from 'lucide-vue-next'
import { computed, nextTick, ref } from 'vue'

import { isApiError, type ApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import { UiBadge, UiButton, UiCheckbox, UiFileField, UiMonthPicker, UiNotice, UiStatTile } from '@/shared/ui'

import { describeApiError } from '@/features/kepegawaian/services/apiErrors'

import { labelPeriode, slipGajiAdminService } from '../services/slipGajiAdmin.service'
import type { BarisPratinjau, GalatImpor, HasilImpor, PratinjauImpor, StatusBarisImpor } from '../types'

const emit = defineEmits<{ selesai: [periode: string | null] }>()

const berkas = ref<File | null>(null)
const filter = ref('')
const pratinjau = ref<PratinjauImpor | null>(null)
const timpa = ref(true)
const hasil = ref<HasilImpor | null>(null)
const memproses = ref(false)
const failure = ref<string | null>(null)
const galatField = ref<Record<string, string>>({})
const konflik = ref(false)
/** Token pratinjau sudah dihapus server (commit gagal sesudah dimuat): Simpan tidak ditawarkan lagi. */
const tokenHabis = ref(false)
const batalEl = ref<{ $el?: HTMLElement } | null>(null)

/**
 * Tombol Simpan diganti keterangan; fokus dipindah ke Batal agar fokus keyboard tidak lepas ke body. Ditunda satu
 * tick timer sesudah render, karena ConfirmDialog (radix) mengembalikan fokus ke pemicunya (Simpan, sudah hilang) lewat
 * `setTimeout` saat ditutup.
 */
async function fokusKeBatal(): Promise<void> {
  await nextTick()
  setTimeout(() => batalEl.value?.$el?.focus(), 0)
}
const konfirmasi = ref(false)
const kunciUnggah = ref(0)

const STATUS: Record<StatusBarisImpor, { label: string; tone: 'success' | 'warning' | 'danger'; baris: string }> = {
  valid: { label: 'Valid', tone: 'success', baris: '' },
  duplikat: { label: 'Duplikat', tone: 'warning', baris: 'bg-warning-soft/60' },
  galat: { label: 'Galat', tone: 'danger', baris: 'bg-danger-soft/60' },
}

const akanDisimpan = computed(() => {
  const p = pratinjau.value
  if (!p) return 0
  return p.baris.filter((b) => {
    const r = timpa.value ? b.rencana_bila_timpa : b.rencana_bila_tidak_timpa
    return r === 'sisip' || r === 'perbarui'
  }).length
})

function keterangan(b: BarisPratinjau): string {
  if (b.galat.length > 0) return ''
  if (b.status === 'duplikat') return timpa.value ? 'Data periode ini sudah ada; akan diperbarui (timpa).' : 'Data periode ini sudah ada; akan dilewati.'
  return 'Siap disimpan'
}

/**
 * CR-082 (T5A-02): server kadang sudah memberi awalan lokasi "Sheet <sheet> baris <n>" (BarisImpor.php), kadang tidak (mis.
 * NIP tidak terdaftar). Awalan hanya ditambahkan bila pesan belum berawalan lokasi apa pun, termasuk sheet lain (galat
 * lintas sheet milik baris kunci), supaya label tidak ganda.
 */
const AWALAN_LOKASI = /^Sheet \S+ baris \d+\b/

function labelGalat(g: GalatImpor): string {
  if (AWALAN_LOKASI.test(g.pesan)) return g.pesan
  return `Sheet ${g.sheet} baris ${g.baris}: ${g.pesan}`
}

function pilihBerkas(file: File | null): void {
  berkas.value = file
  failure.value = null
  galatField.value = {}
}

async function validasi(): Promise<void> {
  if (!berkas.value || memproses.value) return
  memproses.value = true
  failure.value = null
  galatField.value = {}
  konflik.value = false
  tokenHabis.value = false
  hasil.value = null
  try {
    pratinjau.value = await slipGajiAdminService.pratinjau(berkas.value, filter.value || null)
    timpa.value = pratinjau.value.timpa_bawaan
  } catch (err) {
    pratinjau.value = null
    if (isApiError(err) && err.status === 422 && err.errors) {
      galatField.value = Object.fromEntries(Object.entries(err.errors).map(([k, v]) => [k, String(v[0] ?? '')]))
    }
    failure.value = isApiError(err) && err.status === 422 && err.message ? err.message : describeApiError(err).message
  } finally {
    memproses.value = false
  }
}

const PESAN_COMMIT_TAK_PASTI =
  'Server tidak memberi jawaban yang jelas, sehingga data mungkin sudah tersimpan. Periksa data slip gaji periode ini lebih dulu sebelum mengunggah ulang berkas.'

/** Status commit gagal yang membuat server menghapus token pratinjau (CR-186). 409 tetap di sini sampai putusan QB-15. */
function tokenDihapus(status: number | null): boolean {
  return status !== null && (status === 404 || status === 409 || status === 410 || status === 422 || status >= 500)
}

/** Body galat berbentuk envelope backend `{status:'error', message}` (bukan halaman galat proxy). */
function berEnvelope(err: ApiError): boolean {
  const body = err.original?.response?.data as { status?: unknown; message?: unknown } | undefined
  return typeof body === 'object' && body !== null && body.status === 'error' && typeof body.message === 'string' && body.message !== ''
}

async function simpan(): Promise<void> {
  const p = pratinjau.value
  if (!p || tokenHabis.value) return
  memproses.value = true
  failure.value = null
  try {
    hasil.value = await slipGajiAdminService.commit(p.token_pratinjau, timpa.value)
    konfirmasi.value = false
    const periodeHasil = hasil.value.baris.find((b) => b.hasil === 'sisip' || b.hasil === 'perbarui')?.periode ?? null
    pratinjau.value = null
    emit('selesai', periodeHasil)
  } catch (err) {
    konfirmasi.value = false
    if (isApiError(err) && tokenDihapus(err.status)) {
      tokenHabis.value = true
      const tanpaEnvelope = err.status !== null && err.status >= 500 && !berEnvelope(err)
      konflik.value = !tanpaEnvelope
      failure.value = tanpaEnvelope ? PESAN_COMMIT_TAK_PASTI : err.message || describeApiError(err).message
      void fokusKeBatal()
    } else {
      konflik.value = false
      failure.value = isApiError(err) && err.message && err.status !== null && err.status < 500 ? err.message : describeApiError(err).message
    }
  } finally {
    memproses.value = false
  }
}

function ulang(): void {
  pratinjau.value = null
  hasil.value = null
  berkas.value = null
  failure.value = null
  konflik.value = false
  tokenHabis.value = false
  galatField.value = {}
  kunciUnggah.value += 1
}

// CR-275: sel tabel pratinjau V5.
const TH = 'whitespace-nowrap border-b border-v5-border-subtle bg-slate-50 px-4 py-3 text-[0.75rem] font-normal leading-4 text-v5-text-muted'
const TD = 'border-b border-v5-border-subtle px-4 py-3 text-[0.875rem] leading-5 text-v5-text'
</script>

<template>
  <div class="space-y-4">
    <!-- CR-275: tampilan V5 (Figma Fase 5 C-02) — panel putih ber-radius V5 di dalam kartu kaca halaman, tabel pratinjau V5. -->
    <UiNotice v-if="failure" appearance="v5" tone="danger" data-testid="impor-failure">
      {{ failure }}
      <template v-if="konflik"> Silakan unggah ulang berkas untuk membuat pratinjau baru.</template>
    </UiNotice>

    <!-- Langkah 1 -->
    <section v-if="!pratinjau && !hasil" class="space-y-4 rounded-v5-lg border border-v5-border-subtle bg-white p-5" aria-labelledby="impor-langkah-1">
      <h2 id="impor-langkah-1" class="text-[1rem] font-semibold leading-6 text-v5-text">Langkah 1: Unggah Berkas</h2>
      <UiFileField
        :key="kunciUnggah"
        label="Berkas data gaji (.xlsx / .xls)"
        :allowed="['xlsx', 'xls']"
        :max-mb="5"
        hint="Sheet GPP dan TK sesuai templat data gaji dari Biro Perencanaan Keuangan."
        :disabled="memproses"
        appearance="tombol"
        data-testid="impor-berkas"
        @change="pilihBerkas"
      />
      <p v-if="galatField.berkas" class="text-[0.8125rem] leading-5 text-danger-strong" data-testid="impor-galat-berkas">{{ galatField.berkas }}</p>
      <div class="max-w-xs">
        <UiMonthPicker
          v-model="filter"
          aria-label="Filter periode sebelum validasi (opsional)"
          placeholder="Semua periode"
          :invalid="Boolean(galatField.filter_bulan)"
          data-testid="impor-filter"
        />
        <p class="mt-1 text-[0.75rem] leading-4 text-v5-text-muted">
          Filter periode (opsional): bila berkas berisi banyak periode, hanya baris periode ini yang divalidasi dan disimpan.
        </p>
      </div>
      <UiButton :disabled="!berkas" :loading="memproses" data-testid="impor-validasi" @click="validasi">
        <Upload class="h-4 w-4" aria-hidden="true" /> Validasi &amp; Pratinjau
      </UiButton>
    </section>

    <!-- Langkah 2 -->
    <section v-if="pratinjau" class="space-y-4" aria-labelledby="impor-langkah-2" data-testid="impor-pratinjau">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 id="impor-langkah-2" class="text-[1rem] font-semibold leading-6 text-v5-text">
          Langkah 2: Pratinjau &amp; Validasi<template v-if="pratinjau.filter"> · {{ labelPeriode(pratinjau.filter) }}</template>
        </h2>
        <UiButton ref="batalEl" variant="secondary" appearance="v5" :disabled="memproses" data-testid="impor-batal" @click="ulang">Batal</UiButton>
      </div>
      <div class="grid grid-cols-2 gap-3 sm:grid-cols-4" data-testid="impor-ringkasan">
        <UiStatTile label="Total Baris" :value="pratinjau.baris.length" tone="neutral" appearance="v5" />
        <UiStatTile label="Valid" :value="pratinjau.ringkasan.valid" tone="neutral" appearance="v5" />
        <UiStatTile label="Duplikat" :value="pratinjau.ringkasan.duplikat" tone="neutral" appearance="v5" />
        <UiStatTile label="Galat" :value="pratinjau.ringkasan.galat" tone="neutral" appearance="v5" />
      </div>
      <UiNotice v-if="pratinjau.ringkasan.galat > 0" appearance="v5" tone="warning">
        Ditemukan {{ pratinjau.ringkasan.galat }} baris bermasalah. Baris bermasalah dilewati saat penyimpanan; perbaiki berkas lalu unggah ulang bila perlu.
      </UiNotice>

      <div class="scrollbar-slim max-h-[60vh] overflow-auto rounded-v5-lg border border-v5-border-subtle bg-white" data-testid="impor-tabel">
        <table class="w-full min-w-[44rem] border-collapse text-left">
          <thead class="sticky top-0 z-10">
            <tr>
              <th scope="col" :class="TH">Sheet</th>
              <th scope="col" :class="TH">Baris</th>
              <th scope="col" :class="TH">NIP</th>
              <th scope="col" :class="TH">Nama Pegawai</th>
              <th scope="col" :class="TH">Periode</th>
              <th scope="col" :class="TH">Status</th>
              <th scope="col" :class="TH">Keterangan</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="pratinjau.baris.length === 0">
              <td colspan="7" class="p-0"><div class="isi-kosong px-4 py-6 text-center text-[0.875rem] text-v5-text-secondary">Berkas tidak berisi baris data.</div></td>
            </tr>
            <tr
              v-for="b in pratinjau.baris"
              :key="`${b.sheet}-${b.nomor}`"
              :class="STATUS[b.status]?.baris"
              :data-status="b.status"
              :data-testid="`impor-baris-${b.sheet}-${b.nomor}`"
            >
              <td :class="[TD, 'whitespace-nowrap text-v5-text-secondary']">{{ b.sheet }}</td>
              <td :class="[TD, 'tabular-nums text-v5-text-secondary']">{{ b.nomor }}</td>
              <td :class="[TD, 'whitespace-nowrap tabular-nums']">{{ b.nip ?? '-' }}</td>
              <td :class="TD">{{ b.nama ?? '-' }}</td>
              <td :class="[TD, 'whitespace-nowrap text-v5-text-secondary']">{{ labelPeriode(b.periode) }}</td>
              <td :class="TD">
                <UiBadge :tone="STATUS[b.status]?.tone ?? 'neutral'" size="sm" dot>{{ STATUS[b.status]?.label ?? b.status }}</UiBadge>
              </td>
              <td :class="TD">
                <ul v-if="b.galat.length > 0" class="list-disc space-y-0.5 pl-4 text-danger-strong">
                  <li v-for="(g, i) in b.galat" :key="i">{{ g.pesan }}</li>
                </ul>
                <span v-else class="text-v5-text-secondary">{{ keterangan(b) }}</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="space-y-1 rounded-v5-lg border border-v5-border-subtle bg-white p-4" data-testid="impor-timpa">
        <UiCheckbox v-model="timpa" label="Timpa data yang sudah ada" :disabled="memproses" />
        <p class="pl-7 text-[0.75rem] leading-4 text-v5-text-muted">
          Bila dicentang, data pegawai pada periode yang sama diperbarui dengan data dari berkas; bila tidak, baris duplikat dilewati.
        </p>
      </div>

      <p v-if="tokenHabis" class="text-right text-[0.875rem] leading-5 text-v5-text-secondary" data-testid="impor-token-habis">
        Pratinjau ini tidak berlaku lagi. Gunakan Batal untuk mengunggah ulang berkas.
      </p>
      <div v-else class="flex justify-end">
        <UiButton :disabled="akanDisimpan === 0" :loading="memproses" data-testid="impor-simpan" @click="konfirmasi = true">Simpan ke Database</UiButton>
      </div>
    </section>

    <!-- Hasil -->
    <section v-if="hasil" class="space-y-4 rounded-v5-lg border border-v5-border-subtle bg-white p-5" aria-labelledby="impor-hasil" data-testid="impor-hasil">
      <h2 id="impor-hasil" class="text-[1rem] font-semibold leading-6 text-v5-text">Proses Impor Selesai</h2>
      <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        <UiStatTile label="Baris Baru" :value="hasil.disisip" tone="neutral" appearance="v5" />
        <UiStatTile label="Diperbarui" :value="hasil.diperbarui" tone="neutral" appearance="v5" />
        <UiStatTile label="Dilewati" :value="hasil.dilewati" tone="neutral" appearance="v5" />
        <UiStatTile label="Gagal" :value="hasil.gagal" tone="neutral" appearance="v5" />
      </div>
      <div v-if="hasil.baris.some((b) => b.galat.length > 0)">
        <h3 class="mb-1 text-[0.875rem] font-semibold leading-5 text-danger-strong">Rincian baris yang gagal</h3>
        <ul class="list-disc space-y-0.5 pl-5 text-[0.875rem] leading-5 text-danger-strong" data-testid="impor-hasil-galat">
          <template v-for="b in hasil.baris" :key="`${b.nip}-${b.periode}`">
            <li v-for="(g, i) in b.galat" :key="i">{{ labelGalat(g) }}</li>
          </template>
        </ul>
      </div>
      <UiButton variant="secondary" appearance="v5" data-testid="impor-ulang" @click="ulang">Impor Berkas Lain</UiButton>
    </section>

    <ConfirmDialog
      v-model:open="konfirmasi"
      title="Konfirmasi Impor Gaji"
      :description="`Simpan ${akanDisimpan} baris ke database gaji pegawai? Duplikat: ${pratinjau?.ringkasan.duplikat ?? 0} (${timpa ? 'diperbarui' : 'dilewati'}); baris galat dilewati.`"
      confirm-label="Ya, Simpan ke Database"
      :loading="memproses"
      @confirm="simpan"
    />
  </div>
</template>
