<script setup lang="ts">
/**
 * Kelola Slip Gaji (D-10/D-11 jalur admin, PRD Fase 5A §7.8.1; role 1, 3) [K `admin_list.php`, `admin_import.php`]:
 * tab Monitoring (filter, ringkasan, tabel + ⋮ Edit/Lihat detail/Cetak PDF/Buka ulang) dan tab Impor (unggah →
 * pratinjau → simpan). Role 3 hanya melihat satkernya (dipaksa server); filter satker hanya untuk role 1. Tab terpilih
 * tersimpan di query `?tab=` (bukan data slip). Halaman tanpa frame Figma → pola komponen Fase 3 (AGENTS §3.6).
 */
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { Role } from '@/features/auth/types'
import { useAuthStore } from '@/features/auth/stores/auth.store'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiCard, UiTabs } from '@/shared/ui'
import type { TabItem } from '@/shared/ui'

import SlipGajiImpor from '../components/SlipGajiImpor.vue'
import SlipGajiMonitoring from '../components/SlipGajiMonitoring.vue'

const crumbs = [{ label: 'Beranda', to: { name: 'home' } }, { label: 'Presensi' }, { label: 'Kelola Slip Gaji' }]
const tabs: TabItem[] = [
  { value: 'monitoring', label: 'Monitoring' },
  { value: 'impor', label: 'Impor' },
]

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const tab = computed<string>({
  get: () => (route.query.tab === 'impor' ? 'impor' : 'monitoring'),
  set: (v) => void router.replace({ query: { ...route.query, tab: v === 'impor' ? 'impor' : undefined } }),
})
const bolehFilterSatker = computed(() => auth.role === Role.SUPER_ADMIN)

/** Periode hasil impor terakhir → Monitoring dibuka pada periode itu [K tombol "Lihat Rekap" `admin_import.php:180`]. */
const periodeImpor = ref<string | undefined>(undefined)
const kunciMonitoring = ref(0)

function onImporSelesai(periode: string | null): void {
  if (!periode) return
  periodeImpor.value = periode
  kunciMonitoring.value += 1
}
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <!-- CR-275: tampilan V5 (Figma Fase 5 C-01/C-02) — satu kartu kaca "Kelola Slip Gaji" berisi keterangan, tab, lalu isi tab.
         Hanya tab Monitoring (tabel) yang mengisi tinggi; tab Impor (formulir) tetap menggulir normal (CR-069). -->
    <div :class="tab === 'monitoring' ? 'page-fill flex flex-col' : ''" data-testid="slip-gaji-kelola-page">
      <h1 class="sr-only">Kelola Slip Gaji</h1>
      <UiCard glass title="Kelola Slip Gaji" flush :fill="tab === 'monitoring'" :class="tab === 'monitoring' ? 'flex min-h-0 flex-1 flex-col' : ''" data-testid="slip-kelola-panel">
        <div class="shrink-0 space-y-3 border-t border-white/60 px-5 pt-4">
          <p class="text-[0.875rem] leading-5 text-v5-text-secondary" data-testid="slip-kelola-keterangan">
            {{ auth.role === Role.ADMIN_SATKER ? 'Monitor dan kelola slip gaji pegawai di satker Anda.' : 'Monitor dan kelola slip gaji seluruh pegawai.' }}
          </p>
          <UiTabs v-model="tab" :items="tabs" aria-label="Kelola Slip Gaji" data-testid="slip-kelola-tabs" />
        </div>

        <SlipGajiMonitoring v-if="tab === 'monitoring'" :key="kunciMonitoring" :boleh-filter-satker="bolehFilterSatker" :awal="periodeImpor" />
        <div v-else class="p-5"><SlipGajiImpor @selesai="onImporSelesai" /></div>
      </UiCard>
    </div>
  </RedesignShell>
</template>
