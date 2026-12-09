<script setup lang="ts">
/**
 * Halaman Notifikasi (`/notifikasi`, daftar notifikasi milik pengguna — role 2, 3, 6, 7; legacy `hr/notification/index`).
 * CR-240: tab Butuh Approval / Histori Approval pindah ke halaman sendiri di submenu Notifikasi
 * (`/notifikasi/butuh-approval`, `/notifikasi/histori-approval`); `?tab=` lama dialihkan oleh route.
 * Tanpa frame Figma: mengikuti pola halaman daftar lain (AGENTS.md §3.6, dicatat di README fitur).
 * Di atas daftar: entri "Tiket Halo Simpeg (n)" menuju helpdesk (H8-15 (b), MAKE-073).
 */
import { MessageCircle } from 'lucide-vue-next'
import { computed } from 'vue'
import { RouterLink } from 'vue-router'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { tujuanEntriTiket } from '@/features/halo-simpeg/entriTiket'
import { haloState } from '@/features/halo-simpeg/stores/haloSimpeg'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiCard } from '@/shared/ui'

import DaftarNotifikasiTab from '../components/DaftarNotifikasiTab.vue'
import { useRingkasanNotifikasi } from '../composables/useRingkasanNotifikasi'
import { NOTIFIKASI_HAPUS_ROLES, NOTIFIKASI_ROLES } from '../roles'

const auth = useAuthStore()
const { ringkasan } = useRingkasanNotifikasi()

const crumbs = [{ label: 'Beranda', to: { name: 'home' } }, { label: 'Notifikasi' }]

const role = computed(() => auth.role)
const punya = (daftar: readonly number[]) => role.value !== null && daftar.includes(role.value)

const bolehHapus = computed(() => punya(NOTIFIKASI_HAPUS_ROLES))

/**
 * Entri "Tiket Halo Simpeg (n)" (✔ H8-15 (b), MAKE-073): angka = `tiket_belum_dibaca` ringkasan lonceng; tampil hanya bila
 * > 0 (null = sumber belum aktif) dan role ∈ NOTIFIKASI_ROLES.
 */
const jumlahTiket = computed(() => (punya(NOTIFIKASI_ROLES) ? (ringkasan.value?.tiket_belum_dibaca ?? 0) : 0))
const tujuanTiket = computed(() => tujuanEntriTiket(haloState.ringkasan))
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <UiCard title="Notifikasi" class="page-fill" fill data-testid="notifikasi-page">
      <RouterLink
        v-if="jumlahTiket > 0"
        :to="tujuanTiket"
        class="mb-4 flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-body2 font-medium text-slate-700 transition-colors hover:border-brand-tertiary hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
        data-testid="notifikasi-entri-tiket"
      >
        <MessageCircle class="h-5 w-5 shrink-0 text-brand-primary" aria-hidden="true" />
        <span class="flex-1">Tiket Halo Simpeg ({{ jumlahTiket }})</span>
      </RouterLink>
      <DaftarNotifikasiTab :boleh-hapus="bolehHapus" />
    </UiCard>
  </RedesignShell>
</template>
