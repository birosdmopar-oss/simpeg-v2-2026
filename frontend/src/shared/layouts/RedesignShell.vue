<script setup lang="ts">
/**
 * Kerangka aplikasi untuk satu halaman (sidebar, navbar, breadcrumb, konten) — dipakai setiap view berlogin:
 * `<RedesignShell :breadcrumbs="crumbs"> … </RedesignShell>`.
 *
 * CR-310: kerangka sebenarnya ada di `ShellKerangka.vue`. Di aplikasi, kerangka dipasang SEKALI oleh layout rute induk
 * (`AppLayout.vue`); `<RedesignShell>` di dalam halaman lalu hanya meneruskan `breadcrumbs` ke kerangka induk dan merender
 * isinya, sehingga pindah halaman tidak memasang ulang kerangka (dan tidak mengulang pemuatan lonceng, Halo, popup, token
 * push). Tanpa kerangka induk (mis. halaman dipasang sendiri di test) pembungkus ini merender kerangka lengkap seperti
 * sebelumnya.
 */
import { inject, onBeforeUnmount, watchEffect } from 'vue'

import type { Crumb } from '@/shared/ui'

import { KUNCI_KERANGKA } from './kerangka'
import ShellKerangka from './ShellKerangka.vue'

const props = defineProps<{ breadcrumbs?: Crumb[] }>()

const induk = inject(KUNCI_KERANGKA, null)

if (induk !== null) {
  const id = Symbol('jejak-halaman')
  watchEffect(() => induk.setJejak(id, props.breadcrumbs))
  onBeforeUnmount(() => induk.lepasJejak(id))
}
</script>

<template>
  <slot v-if="induk !== null" />
  <ShellKerangka v-else :breadcrumbs="breadcrumbs"><slot /></ShellKerangka>
</template>
