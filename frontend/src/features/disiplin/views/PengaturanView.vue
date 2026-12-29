<script setup lang="ts">
/**
 * Pengaturan modul Disiplin — Super Admin (PRD §6.2 `/disiplin/pengaturan/:tab`, §7.10; prototipe v31 `vPengaturan()`; tanpa
 * frame Figma, PN-D7). Lima tab urut v31: Parameter tenggat, Petugas dan peran, Jenis hukuman, Matriks kewenangan, Kode alasan
 * dan jenis dokumen. Tab = segmen URL (bisa dibagikan/dibuka langsung). Isi tab berupa tabel → `page-fill`; formulir tambah/ubah
 * di dialog supaya tabel tetap satu area gulir (AGENTS.md §3.4).
 */
import { computed } from 'vue'
import { useRouter } from 'vue-router'

import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiTabs } from '@/shared/ui'

import PengaturanJenisHukuman from '../components/pengaturan/PengaturanJenisHukuman.vue'
import PengaturanKode from '../components/pengaturan/PengaturanKode.vue'
import PengaturanMatriks from '../components/pengaturan/PengaturanMatriks.vue'
import PengaturanParameter from '../components/pengaturan/PengaturanParameter.vue'
import PengaturanPetugas from '../components/pengaturan/PengaturanPetugas.vue'

type TabPengaturan = 'parameter' | 'petugas' | 'hukuman' | 'matriks' | 'kode'

const props = defineProps<{ tab: TabPengaturan }>()
const router = useRouter()

const TABS: { value: TabPengaturan; label: string }[] = [
  { value: 'parameter', label: 'Parameter tenggat' },
  { value: 'petugas', label: 'Petugas dan peran' },
  { value: 'hukuman', label: 'Jenis hukuman' },
  { value: 'matriks', label: 'Matriks kewenangan' },
  { value: 'kode', label: 'Kode alasan dan jenis dokumen' },
]

const aktif = computed(() => props.tab)

function pilih(v: string): void {
  void router.replace({ name: 'disiplin-pengaturan', params: { tab: v } })
}
</script>

<template>
  <RedesignShell>
    <section class="page-fill flex flex-col gap-4" data-testid="disiplin-pengaturan">
      <div>
        <h1 class="text-xl font-semibold text-slate-900">Pengaturan</h1>
        <p class="text-sm text-v5-text-secondary">Konfigurasi menu Disiplin Terintegrasi.</p>
      </div>
      <UiTabs :model-value="aktif" :items="TABS" variant="underline-v5" aria-label="Pengaturan Disiplin" data-testid="disiplin-pengaturan-tab" @update:model-value="pilih" />
      <div role="tabpanel" :aria-label="TABS.find((t) => t.value === aktif)?.label" class="flex min-h-0 flex-1 flex-col">
        <PengaturanParameter v-if="aktif === 'parameter'" />
        <PengaturanPetugas v-else-if="aktif === 'petugas'" />
        <PengaturanJenisHukuman v-else-if="aktif === 'hukuman'" />
        <PengaturanMatriks v-else-if="aktif === 'matriks'" />
        <PengaturanKode v-else />
      </div>
    </section>
  </RedesignShell>
</template>
