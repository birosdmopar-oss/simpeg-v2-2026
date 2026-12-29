<script setup lang="ts">
/**
 * Panel percakapan tiket (B2, E-04; pola gelembung Gambar 33/34, tanpa frame Figma H8-9). Sumber = `detailTiket.detail`.
 * - Header: subjek (menerima fokus saat panel dibuka), kategori ("—" bila NULL), pemilik, tanggal dibuat, status, dan
 *   `ditutup_oleh_label` (null pada tiket Closed = tanpa nama penutup).
 * - Pesan (CR-368, Figma `3227:278342`): selebar panel, nama pengirim + waktu di atas; biru muda = pesan sendiri, abu = lawan
 *   bicara; `pengirim_label` ditampilkan apa adanya (dihitung BE, D7 (a)); isi sebagai teks (`white-space: pre-wrap`, tanpa `v-html`, BP8-4).
 * - Lampiran lama/baru lewat E-04 sebagai blob (AC-E08.9), object URL dicabut sesudah klik unduh (`simpanBerkas`).
 * - Petugas tiket (bukan pemilik): `snapshot` pelapor di header lewat tombol "Data pelapor" (`DataPelapor`) [K `VD:21-26`]; centang "Ingatkan Saya Kembali?" (`ingatkan_24_jam`, F8-11) hanya bila `pengingat !== null`, jatuh tempo tampil
 *   bila `pengingat.aktif`.
 * - Form balas hanya bila `bisa_balas`; tiket berkategori NULL → catatan pengganti (H8-16 (a1)); 422 tiket ditutup / tanpa
 *   balasan / tanpa kategori → pesan BE + detail dimuat ulang.
 */
import { ArrowLeft, Paperclip, Send } from 'lucide-vue-next'
import { computed, nextTick, onBeforeUnmount, reactive, ref, watch } from 'vue'

import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import { isApiError } from '@/lib/axios'
import FormField from '@/shared/components/FormField.vue'
import { formatApiDateTime } from '@/shared/utils/dateTime'
import { UiBadge, UiButton, UiCheckbox, UiFileField, UiNotice, UiContentSkeleton } from '@/shared/ui'
import { galatPerKolom } from '@/shared/utils/galatKolom'

import { BATAS_TIKET, EKSTENSI_LAMPIRAN, KODE_GALAT_TIKET, TEKS_GALAT_TIKET } from '../constants'
import { balasFormSchema } from '../schemas'
import { kodeGalat } from '../services/master.service'
import { tiketHaloService } from '../services/tiket.service'
import { balasTiket, bukaTiket, detailTiket } from '../stores/tiket'
import DataPelapor from './DataPelapor.vue'
import type { Lampiran, LampiranRingkas, Pesan } from '../types'

const props = withDefaults(defineProps<{ idTiket: number; tampilKembali?: boolean; bolehBuat?: boolean }>(), { tampilKembali: false, bolehBuat: false })
/** `tiketBaru` (CR-364): tautan "Buat pertanyaan baru" pada tiket yang sudah ditutup. `aksi`: pengguna memulai aksi di thread (kirim balasan), dipakai halaman untuk menutup notice sukses (CR-142 V2). */
const emit = defineEmits<{ kembali: []; aksi: []; tiketBaru: [] }>()

const detail = computed(() => (detailTiket.detail?.id === props.idTiket ? detailTiket.detail : null))
const judulEl = ref<HTMLElement | null>(null)

/** Fokus pindah ke judul thread saat tiket dibuka (8_2 §3a). */
watch(
  () => detail.value?.id,
  async (id) => {
    if (id === undefined) return
    await nextTick()
    judulEl.value?.focus()
  },
  { immediate: true },
)

const warna = (p: Pesan): string => (p.milik_saya ? 'bg-brand-secondary' : 'bg-v5-disabled')
const waktu = (iso: string | null): string => (iso ? (formatApiDateTime(iso) ?? iso) : '—')

/**
 * Review B2 Q1: instance per tiket (`:key`) bisa sudah di-unmount saat respons tiba (pengguna pindah ke tiket lain). Efek
 * sesudah unmount dilewati, dan muat ulang detail hanya bila tiket ini masih yang terbuka (`detailTiket.idDibuka`).
 */
let aktif = true
onBeforeUnmount(() => {
  aktif = false
})

const galatUnduh = ref('')
const mengunduh = ref<number | null>(null)
async function unduh(p: Pesan, lampiran: Lampiran | LampiranRingkas): Promise<void> {
  galatUnduh.value = ''
  mengunduh.value = p.id_inbox_msg
  try {
    const berkas = await tiketHaloService.lampiran(props.idTiket, p.id_inbox_msg)
    simpanBerkas({ blob: berkas.blob, nama: berkas.nama || lampiran.nama })
  } catch (e) {
    if (aktif) galatUnduh.value = isApiError(e) ? e.message : TEKS_GALAT_TIKET.lampiranTidakDitemukan
  } finally {
    if (aktif) mengunduh.value = null
  }
}

// --- form balas ---------------------------------------------------------------------------------------------------------
const balas = reactive({ pesan: '', ingatkan: false })
const arsip = ref<File | null>(null)
const kunciBerkas = ref(0)
const mengirim = ref(false)
const submitted = ref(false)
const galatBalas = ref('')
const galatKolom = ref<Record<string, string>>({})

watch(
  () => props.idTiket,
  () => {
    balas.pesan = ''
    balas.ingatkan = false
    arsip.value = null
    kunciBerkas.value += 1
    submitted.value = false
    galatBalas.value = ''
    galatKolom.value = {}
    galatUnduh.value = ''
  },
)

const galatKlien = computed<Record<string, string>>(() => {
  const r = balasFormSchema.safeParse({ pesan: balas.pesan, arsip: arsip.value, ingatkan_24_jam: false })
  if (r.success) return {}
  const e: Record<string, string> = {}
  for (const i of r.error.issues) e[String(i.path[0] ?? '')] ??= i.message
  return e
})
/** Centang pengingat hanya untuk petugas tiket bukan pemilik (`pengingat !== null`). */
const bolehIngatkan = computed(() => detail.value?.pengingat != null)
// Review S5: `sekarang` reaktif per menit agar label berganti saat jatuh tempo lewat selagi thread terbuka.
const sekarang = ref(Date.now())
const detak = setInterval(() => {
  sekarang.value = Date.now()
}, 60_000)
onBeforeUnmount(() => clearInterval(detak))
/** Jatuh tempo pengingat sudah lewat (perbandingan instan UTC, aman lintas zona). */
const pengingatLewat = computed(() => {
  const jt = detail.value?.pengingat?.jatuh_tempo
  return jt ? new Date(jt).getTime() <= sekarang.value : false
})
const errBalas = (f: string): string | undefined => galatKolom.value[f] ?? (submitted.value ? galatKlien.value[f] : undefined)

/**
 * CR-396 (O-81): galat dari server hilang begitu isiannya diubah. Pesan umum hilang saat isian mana pun diubah. Sinkron supaya
 * pengosongan form sesudah terkirim atau ubah-lalu-kirim tidak menghapus galat kiriman berikutnya.
 */
function lepasGalat(kolom: string): void {
  galatBalas.value = ''
  if (kolom in galatKolom.value) delete galatKolom.value[kolom]
}
watch(() => balas.pesan, () => lepasGalat('pesan'), { flush: 'sync' })
watch(arsip, () => lepasGalat('arsip'), { flush: 'sync' })
watch(() => balas.ingatkan, () => lepasGalat('ingatkan_24_jam'), { flush: 'sync' })

/** Kode yang berarti keadaan tiket berubah di server → detail dimuat ulang agar flag `bisa_*` terbaru. */
const KODE_MUAT_ULANG: string[] = [KODE_GALAT_TIKET.tiketDitutup, KODE_GALAT_TIKET.tiketTanpaBalasan, KODE_GALAT_TIKET.tiketTanpaKategori]

async function kirim(): Promise<void> {
  submitted.value = true
  galatBalas.value = ''
  galatKolom.value = {}
  if (Object.keys(galatKlien.value).length > 0 || mengirim.value) return
  emit('aksi')
  mengirim.value = true
  try {
    // Centang hanya dikirim bila tiket punya pengingat (petugas tiket bukan pemilik); selain itu selalu 0 (F8-11).
    await balasTiket(props.idTiket, { pesan: balas.pesan, arsip: arsip.value, ingatkan_24_jam: bolehIngatkan.value && balas.ingatkan })
    balas.pesan = ''
    balas.ingatkan = false
    arsip.value = null
    kunciBerkas.value += 1
    submitted.value = false
  } catch (e) {
    if (!aktif) return
    galatKolom.value = galatPerKolom(e, (k) => (k === 'msg' ? 'pesan' : k))
    const pesan = isApiError(e) ? e.message : 'Pesan tidak terkirim. Silakan coba lagi.'
    galatBalas.value = Object.values(galatKolom.value).includes(pesan) ? '' : pesan
    const kode = kodeGalat(e)
    if (kode !== null && KODE_MUAT_ULANG.includes(kode) && detailTiket.idDibuka === props.idTiket) void bukaTiket(props.idTiket)
  } finally {
    if (aktif) mengirim.value = false
  }
}
</script>

<template>
  <section class="flex min-h-0 flex-1 flex-col" aria-labelledby="halo-thread-judul" data-testid="halo-thread">
    <div v-if="tampilKembali" class="mb-3">
      <UiButton variant="secondary" size="sm" data-testid="halo-thread-kembali" @click="emit('kembali')">
        <template #icon-left><ArrowLeft class="h-4 w-4" aria-hidden="true" /></template>
        Kembali ke daftar
      </UiButton>
    </div>

    <UiContentSkeleton v-if="detailTiket.statusDetail === 'memuat' && !detail" varian="daftar" class="py-8" />
    <div v-else-if="detailTiket.statusDetail === 'galat'" class="space-y-3 py-6" data-testid="halo-thread-galat">
      <p class="text-[0.8125rem] leading-5 text-danger" role="alert">{{ detailTiket.galatDetail?.pesan }}</p>
      <UiButton
        v-if="(detailTiket.galatDetail?.status ?? 500) >= 500 || detailTiket.galatDetail?.status === null"
        size="sm"
        variant="secondary"
        appearance="outline"
        @click="bukaTiket(idTiket)"
      >
        Muat ulang
      </UiButton>
    </div>

    <template v-else-if="detail">
      <header class="border-b border-v5-border-subtle pb-3">
        <div class="flex flex-wrap items-start justify-between gap-2">
          <h2 id="halo-thread-judul" ref="judulEl" tabindex="-1" class="min-w-0 basis-full break-words sm:flex-1 sm:basis-0 text-[1.0625rem] font-semibold leading-[1.625rem] tracking-[-0.2px] text-v5-text focus:outline-none" data-testid="halo-thread-judul">
            {{ detail.subjek }}
          </h2>
          <div class="flex shrink-0 items-center gap-2">
            <UiBadge :tone="detail.status === 'open' ? 'info' : 'neutral'" dot :data-status="detail.status">
              <span class="sr-only">Status: </span>{{ detail.status === 'open' ? 'Terbuka' : 'Ditutup' }}
            </UiBadge>
            <DataPelapor v-if="detail.snapshot" :nama="detail.pemilik_nama" :snapshot="detail.snapshot" />
          </div>
        </div>
        <dl class="mt-1 flex flex-wrap gap-x-3 gap-y-0.5 text-[0.8125rem] leading-5 text-v5-text-muted">
          <div><dt class="inline">Kategori</dt> <dd class="inline" data-testid="halo-thread-kategori">{{ detail.kategori?.nama ?? '—' }}</dd></div>
          <div><dt class="sr-only">Pemilik</dt><dd>{{ detail.pemilik_nama }}</dd></div>
          <div><dt class="inline">dibuat</dt> <dd class="inline">{{ waktu(detail.dibuat_pada) }}</dd></div>
          <div v-if="detail.status === 'closed' && detail.ditutup_oleh_label" data-testid="halo-thread-ditutup">
            <dt class="inline">Ditutup oleh</dt> <dd class="inline">{{ detail.ditutup_oleh_label }}</dd>
          </div>
        </dl>
      </header>

      <p v-if="galatUnduh" class="mt-3 text-[0.8125rem] leading-5 text-danger" role="alert" data-testid="halo-thread-galat-unduh">{{ galatUnduh }}</p>

      <ol class="scrollbar-slim mt-3 flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto pr-1" aria-label="Pesan" data-testid="halo-thread-pesan">
        <li v-if="detail.pesan.length === 0" class="py-6 text-center text-[0.8125rem] leading-5 text-v5-text-muted">Belum ada pesan.</li>
        <li
          v-for="p in detail.pesan"
          :key="p.id_inbox_msg"
          class="flex flex-col"
          :data-pesan="p.milik_saya ? 'saya' : 'lawan'"
          :data-urutan="p.urutan_pengirim"
          :data-testid="`halo-pesan-${p.id_inbox_msg}`"
        >
          <p class="mb-1 flex flex-wrap items-baseline gap-x-2 text-[0.8125rem] leading-5">
            <span class="font-medium text-v5-text"><span data-testid="halo-pesan-pengirim">{{ p.pengirim_label }}</span><template v-if="p.milik_saya"> (Anda)</template></span>
            <span class="text-[0.75rem] text-v5-text-muted">{{ waktu(p.waktu) }}</span>
          </p>
          <div class="rounded-v5-md px-3 py-2 text-[0.8125rem] leading-5 text-v5-text" :class="warna(p)">
            <p class="whitespace-pre-wrap break-words" data-testid="halo-pesan-isi">{{ p.isi }}</p>
            <UiButton
              v-if="p.lampiran"
              size="sm"
              variant="secondary"
              appearance="ghost"
              class="-ml-2 mt-1 max-w-full"
              :disabled="mengunduh === p.id_inbox_msg"
              :data-testid="`halo-pesan-lampiran-${p.id_inbox_msg}`"
              @click="unduh(p, p.lampiran)"
            >
              <template #icon-left><Paperclip class="h-4 w-4 shrink-0" aria-hidden="true" /></template>
              <span class="truncate">{{ p.lampiran.nama }}</span>
            </UiButton>
          </div>
        </li>
      </ol>

      <div class="mt-3 border-t border-v5-border-subtle pt-3">
        <form v-if="detail.bisa_balas" novalidate class="space-y-3" data-testid="halo-balas-form" @submit.prevent="kirim">
          <p v-if="galatBalas" class="text-[0.8125rem] leading-5 text-danger" role="alert" data-testid="halo-balas-galat">{{ galatBalas }}</p>
          <FormField
            v-model="balas.pesan"
            name="pesan"
            label="Balasan"
            type="textarea"
            required
            :hint="`Maksimal ${BATAS_TIKET.pesan.toLocaleString('id-ID')} karakter.`"
            :max-chars="BATAS_TIKET.pesan"
            :error="errBalas('pesan')"
          />
          <div v-if="bolehIngatkan" data-testid="halo-balas-ingatkan">
            <UiCheckbox v-model="balas.ingatkan" label="Ingatkan Saya Kembali?" :disabled="mengirim" />
            <template v-if="detail.pengingat?.aktif">
              <p class="mt-1 text-caption text-v5-text-muted" data-testid="halo-pengingat-jatuh-tempo">
                {{ pengingatLewat ? 'Pengingat jatuh tempo' : 'Pengingat aktif' }}: {{ waktu(detail.pengingat.jatuh_tempo) }}
              </p>
              <!-- Review B3 R7: bawaan centang kosong [K]; mengirim tanpa centang membatalkan pengingat (notify_pic = 2). -->
              <p class="mt-0.5 text-caption text-v5-text-muted" data-testid="halo-pengingat-hint">Kirim tanpa centang akan membatalkan pengingat.</p>
            </template>
            <p v-if="errBalas('ingatkan_24_jam')" class="mt-1 text-caption text-danger" role="alert">{{ errBalas('ingatkan_24_jam') }}</p>
          </div>
          <div class="sisi-vanya flex items-start justify-between gap-3">
            <div class="min-w-0 flex-1">
              <UiFileField
                :key="kunciBerkas"
                label="Lampiran (opsional)"
                appearance="pil"
                :allowed="[...EKSTENSI_LAMPIRAN]"
                :disabled="mengirim"
                :error="errBalas('arsip')"
                @change="arsip = $event"
              />
            </div>
            <UiButton type="submit" class="shrink-0" :disabled="mengirim" data-testid="halo-balas-kirim">
              <template #icon-left><Send class="h-4 w-4" aria-hidden="true" /></template>
              {{ mengirim ? 'Mengirim...' : 'Kirim' }}
            </UiButton>
          </div>
        </form>
        <UiNotice v-else-if="detail.kategori === null" tone="info" data-testid="halo-balas-tanpa-kategori">
          Pertanyaan ini tidak memiliki kategori. Silakan tambah pertanyaan baru.
        </UiNotice>
        <UiNotice v-else tone="info" data-testid="halo-balas-tertutup">
          {{ detail.status === 'closed' ? 'Percakapan ini telah ditutup.' : 'Percakapan ini tidak menerima balasan.' }}
          <template v-if="galatBalas"><br />{{ galatBalas }}</template>
          <template v-if="detail.status === 'closed' && bolehBuat && !detail.sebagai_petugas">
            Masih ada kendala?
            <button type="button" class="font-semibold underline underline-offset-2 hover:no-underline" data-testid="halo-tertutup-tiket-baru" @click="emit('tiketBaru')">
              Buat pertanyaan baru
            </button>
          </template>
        </UiNotice>
      </div>
    </template>
  </section>
</template>
