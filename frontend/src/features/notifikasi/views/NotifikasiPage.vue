<script setup lang="ts">
/**
 * Halaman Notifikasi (`/notifikasi`, daftar notifikasi milik pengguna — role 2, 3, 6, 7; legacy `hr/notification/index`).
 * CR-240: tab Butuh Approval / Histori Approval pindah ke halaman sendiri di submenu Notifikasi
 * (`/notifikasi/butuh-approval`, `/notifikasi/histori-approval`); `?tab=` lama dialihkan oleh route.
 * Tanpa frame Figma: mengikuti pola halaman daftar lain (AGENTS.md §3.6, dicatat di README fitur).
 * Di atas daftar: entri "Tiket Halo Simpeg (n)" menuju helpdesk (H8-15 (b), MAKE-073).
 * CR-242 (P-7): role 2/6/7 mendapat tab Notifikasi | History Pengajuan (`?tab=pengajuan`); submenu tidak berubah. Role 3
 * tetap satu daftar tanpa tab. Ganti tab membuang filter tab lain dari URL.
 */
import { MessageCircle } from 'lucide-vue-next'
import { computed } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { tujuanEntriTiket } from '@/features/halo-simpeg/entriTiket'
import { haloState } from '@/features/halo-simpeg/stores/haloSimpeg'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiCard, UiTabs } from '@/shared/ui'

import DaftarNotifikasiTab from '../components/DaftarNotifikasiTab.vue'
import HistoryPengajuanTab from '../components/HistoryPengajuanTab.vue'
import { useRingkasanNotifikasi } from '../composables/useRingkasanNotifikasi'
import { NOTIFIKASI_HAPUS_ROLES, NOTIFIKASI_PENGAJUAN_ROLES, NOTIFIKASI_ROLES } from '../roles'

const auth = useAuthStore()
const { ringkasan } = useRingkasanNotifikasi()

const crumbs = [{ label: 'Beranda', to: { name: 'home' } }, { label: 'Notifikasi' }]

const role = computed(() => auth.role)
const punya = (daftar: readonly number[]) => role.value !== null && daftar.includes(role.value)

const bolehHapus = computed(() => punya(NOTIFIKASI_HAPUS_ROLES))

const route = useRoute()
const router = useRouter()
/** CR-242: tab History Pengajuan hanya untuk role pegawai 2/6/7. */
const punyaPengajuan = computed(() => punya(NOTIFIKASI_PENGAJUAN_ROLES))
const TAB_ITEMS = [
  { value: 'notifikasi', label: 'Notifikasi' },
  { value: 'pengajuan', label: 'History Pengajuan' },
]
const tab = computed(() => (punyaPengajuan.value && route.query.tab === 'pengajuan' ? 'pengajuan' : 'notifikasi'))
function gantiTab(v: string): void {
  void router.replace({ query: v === 'pengajuan' ? { tab: 'pengajuan' } : {} })
}

/**
 * Entri "Tiket Halo Simpeg (n)" (✔ H8-15 (b), MAKE-073): angka = `tiket_belum_dibaca` ringkasan lonceng; tampil hanya bila
 * > 0 (null = sumber belum aktif) dan role ∈ NOTIFIKASI_ROLES.
 */
const jumlahTiket = computed(() => (punya(NOTIFIKASI_ROLES) ? (ringkasan.value?.tiket_belum_dibaca ?? 0) : 0))
const tujuanTiket = computed(() => tujuanEntriTiket(haloState.ringkasan))
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <!-- CR-265: `page-fill` di pembungkus (bukan di UiCard: `overflow-hidden` UiCard mengalahkan gulir cadangan `.page-fill`). -->
    <div class="page-fill flex flex-col">
    <UiCard glass title="Notifikasi" fill data-testid="notifikasi-page">
      <RouterLink
        v-if="jumlahTiket > 0"
        :to="tujuanTiket"
        class="mb-4 flex items-center gap-3 rounded-v5-md border border-v5-border-subtle bg-slate-50 px-4 py-3 text-body2 font-medium text-v5-text-secondary transition-colors hover:border-brand-tertiary hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
        data-testid="notifikasi-entri-tiket"
      >
        <MessageCircle class="h-5 w-5 shrink-0 text-brand-primary" aria-hidden="true" />
        <span class="flex-1">Tiket Halo Simpeg ({{ jumlahTiket }})</span>
      </RouterLink>
      <UiTabs
        v-if="punyaPengajuan"
        :model-value="tab"
        :items="TAB_ITEMS"
        variant="underline-v5"
        aria-label="Notifikasi"
        class="mb-4"
        data-testid="notifikasi-tabs"
        @update:model-value="gantiTab"
      />
      <HistoryPengajuanTab v-if="tab === 'pengajuan'" />
      <DaftarNotifikasiTab v-else :boleh-hapus="bolehHapus" />
    </UiCard>
    </div>
  </RedesignShell>
</template>
