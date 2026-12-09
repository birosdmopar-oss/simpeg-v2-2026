<script setup lang="ts">
/**
 * Isi panel lonceng pegawai (CR-242, Figma `2442:25288`; role 2/6/7, K-5 opsi c): 5 pengajuan terbaru dari
 * `GET notifikasi/pengajuan?per_page=5`, dimuat saat panel dibuka (komponen dipasang hanya selama panel terbuka; tanpa
 * polling, badge lonceng tidak berubah). Titik biru = hasil proses yang belum dibaca (`dibaca === false`).
 *
 * - "Tandai semua dibaca" = `POST notifikasi/baca {ids}` untuk item panel yang belum dibaca saja (R1 F-1), lalu panel +
 *   ringkasan lonceng dimuat ulang.
 * - Klik item → Detail Pengajuan (`url_fe`; halaman detail menandai dibaca). "Lihat semua · History Pengajuan" → tab
 *   History Pengajuan. Keduanya memancarkan `tutup`.
 * - Kalimat item = ringkasan data yang diajukan (server); Ditolak menampilkan "Alasan: …". Kalimat status Figma
 *   ("Pengajuan Anda sudah dikirim …") tidak dipasang (teks baru).
 */
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'

import { isApiError } from '@/lib/axios'
import { UiBadge, UiButton, UiSkeleton, UiStateMessage, tipeStateGalat, useToast, type StateMessageType } from '@/shared/ui'

import { useRingkasanNotifikasi } from '../composables/useRingkasanNotifikasi'
import { formatWaktuPengajuan, NADA_STATUS_PENGAJUAN, pathAman } from '../pengajuan'
import { notifikasiService } from '../services/notifikasi.service'
import type { ItemPengajuan } from '../types'

const emit = defineEmits<{ tutup: [] }>()

const router = useRouter()
const toast = useToast()
const { muatUlang: muatUlangRingkasan } = useRingkasanNotifikasi()

const items = ref<ItemPengajuan[] | null>(null)
const galat = ref<{ tipe: StateMessageType; pesan: string } | null>(null)
const menandai = ref(false)

async function muat(): Promise<void> {
  galat.value = null
  try {
    items.value = (await notifikasiService.pengajuan({ per_page: 5 })).items
  } catch (e) {
    galat.value = { tipe: tipeStateGalat(e), pesan: isApiError(e) && e.message ? e.message : 'History pengajuan gagal dimuat.' }
  }
}
onMounted(() => void muat())

const adaBelum = computed(() => (items.value ?? []).some((i) => i.dibaca === false))

/**
 * CR-242 R1 F-1 (putusan Horii 09-12 "hanya pengajuan di panel"): hanya item panel yang belum dibaca yang ditandai
 * (`baca {ids}`), bukan `semua` — notifikasi lain (Konket/LKH, Butuh Approval, berita, tiket) tidak tersentuh. Sesudahnya
 * panel dan ringkasan lonceng dimuat ulang.
 */
async function tandaiSemua(): Promise<void> {
  const ids = (items.value ?? []).filter((i) => i.dibaca === false).map((i) => i.id)
  if (menandai.value || ids.length === 0) return
  menandai.value = true
  try {
    await notifikasiService.baca({ ids })
    void muatUlangRingkasan()
    await muat()
  } catch (e) {
    toast.error(isApiError(e) && e.message ? e.message : 'Notifikasi gagal ditandai dibaca.')
  } finally {
    menandai.value = false
  }
}

function buka(item: ItemPengajuan): void {
  const tujuan = pathAman(item.url_fe)
  if (!tujuan) return
  emit('tutup')
  void router.push(tujuan)
}

function lihatSemua(): void {
  emit('tutup')
  void router.push({ name: 'notifikasi', query: { tab: 'pengajuan' } })
}
</script>

<template>
  <div class="flex min-h-0 flex-col" data-testid="lonceng-panel">
    <div class="flex items-center justify-between gap-3 pb-3">
      <p id="lonceng-panel-judul" class="text-[1.0625rem] font-semibold leading-6 text-v5-text">Notifikasi</p>
      <button
        type="button"
        class="rounded-full px-2 py-1 text-[0.875rem] font-medium text-brand-primary transition hover:bg-brand-secondary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary disabled:cursor-not-allowed disabled:text-v5-text-muted disabled:hover:bg-transparent"
        :disabled="!adaBelum || menandai"
        data-testid="lonceng-baca-semua"
        @click="tandaiSemua"
      >
        Tandai semua dibaca
      </button>
    </div>

    <div v-if="items === null && !galat" class="flex flex-col gap-3 py-2" data-testid="lonceng-loading" aria-busy="true">
      <UiSkeleton v-for="n in 3" :key="n" shape="rect" class="h-14" />
    </div>
    <div v-else-if="galat" data-testid="lonceng-galat" :data-state="galat.tipe">
      <UiStateMessage :type="galat.tipe" :title="galat.pesan" compact>
        <template #actions>
          <UiButton variant="primary" data-testid="lonceng-muat-ulang" @click="muat">{{ galat.tipe === 'offline' ? 'Coba Lagi' : 'Muat Ulang' }}</UiButton>
        </template>
      </UiStateMessage>
    </div>
    <div v-else-if="items && items.length === 0" data-testid="lonceng-empty">
      <UiStateMessage type="no-data" compact />
    </div>
    <ul v-else class="-mx-1 min-h-0 divide-y divide-v5-border-subtle overflow-y-auto scrollbar-slim" aria-labelledby="lonceng-panel-judul">
      <li v-for="item in items ?? []" :key="item.id">
        <button
          type="button"
          class="flex w-full flex-col gap-1 rounded-v5-md px-1 py-3 text-left transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
          :data-testid="`lonceng-item-${item.id.replace(':', '-')}`"
          :data-dibaca="item.dibaca === null ? undefined : String(item.dibaca)"
          :disabled="!pathAman(item.url_fe)"
          @click="buka(item)"
        >
          <span class="flex items-center gap-2">
            <span
              class="h-2 w-2 shrink-0 rounded-full"
              :class="item.dibaca === false ? 'bg-brand-tertiary' : 'bg-v5-disabled'"
              aria-hidden="true"
              data-ui="titik-dibaca"
            />
            <span class="min-w-0 flex-1 text-[0.9375rem] font-medium leading-5 text-v5-text" :class="item.dibaca === false ? 'font-semibold' : ''">
              {{ item.label_jenis }}
            </span>
            <UiBadge :tone="NADA_STATUS_PENGAJUAN[item.status]" dot>{{ item.status_label }}</UiBadge>
          </span>
          <span v-if="item.status === 2 && item.reason_note" class="pl-4 text-[0.8125rem] leading-5 text-v5-text-secondary [overflow-wrap:anywhere]">
            Alasan: {{ item.reason_note }}
          </span>
          <span v-else-if="item.ringkasan" class="pl-4 text-[0.8125rem] leading-5 text-v5-text-secondary [overflow-wrap:anywhere]">{{ item.ringkasan }}</span>
          <span class="pl-4 text-[0.75rem] leading-4 text-v5-text-muted">{{ formatWaktuPengajuan(item.tanggal_diproses ?? item.tanggal_pengajuan) }}</span>
        </button>
      </li>
    </ul>

    <UiButton variant="secondary" class="mt-3 w-full" data-testid="lonceng-lihat-semua" @click="lihatSemua">Lihat semua · History Pengajuan</UiButton>
  </div>
</template>
