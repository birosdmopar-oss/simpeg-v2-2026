<script setup lang="ts">
/**
 * Tooltip custom (AGENTS.md bagian 3, CR-060) — pengganti atribut `title` bawaan browser. Kartu gelap kecil berradius
 * (radix-vue Tooltip, `role="tooltip"`): muncul saat hover dengan jeda singkat ATAU saat elemen difokus keyboard, hilang
 * dengan Esc/blur/pointer keluar, dan menghubungkan pemicu lewat `aria-describedby`. Konten teks polos.
 *
 * Pemakaian: bungkus SATU elemen pemicu (button, tautan, badge, sel teks):
 *   <UiTooltip content="Nama berkas lengkap.pdf"><span class="truncate">…</span></UiTooltip>
 * Pemicu bukan elemen fokus (badge/teks) hanya bisa memunculkannya lewat hover; isinya tetap harus tertulis di tempat
 * lain (mis. teks terpotong yang lengkapnya ada di detail) — jangan menyembunyikan informasi penting hanya di tooltip.
 * `data-tooltip` pada pemicu mencerminkan isi (untuk test/e2e).
 *
 * Atribut lain (`$attrs`) diteruskan ke elemen pemicu (CR-068), sehingga UiTooltip bisa menjadi anak `as-child` dari
 * pemicu popper lain: `<DropdownMenuTrigger as-child><UiTooltip …><button/></UiTooltip></DropdownMenuTrigger>`. JANGAN
 * membungkus pemicu Dropdown/Popover/Select/Combobox dengan UiTooltip: radix-vue memakai satu konteks Popper (inject
 * terdekat), sehingga anchor popper itu terdaftar ke tooltip dan kontennya tertahan di luar layar.
 *
 * CR-257 (aditif): `tembus` = tooltip TEMBUS KLIK PENUH dan tidak bisa di-hover. Untuk tooltip yang isinya sama dengan
 * `aria-label` pemicu (mis. ⋮ "Aksi untuk …"), supaya tooltip yang muncul karena fokus dikembalikan program setelah dialog
 * ditutup tidak menghalangi klik ke elemen di bawahnya:
 * - `pointer-events: none` dipasang di pembungkus popper radix (`[data-radix-popper-content-wrapper]`, `position: fixed`,
 *   akar DismissableLayer tooltip) lewat direktif `vTembus` setiap kali konten dirender (R1 F-1), dan di konten dengan
 *   `!important` sehingga gaya inline `pointer-events: auto` dari DismissableLayer saat layer modal lain terbuka tidak
 *   menimpanya (R1 F-2);
 * - radix `disableHoverableContent`: tooltip menutup saat pointer meninggalkan pemicu.
 *
 * CR-388: fokus yang dikembalikan program (mis. ke ⋮ sesudah dialog ditutup dengan klik atau Enter) tidak memunculkan tooltip;
 * hanya fokus dari navigasi keyboard (`fokusDariNavigasi`) dan hover. Dijaga lewat `open` yang dikendalikan di sini: permintaan
 * buka saat event `focus` berlangsung ditolak bila bukan dari navigasi.
 * Penyimpangan WCAG 1.4.13 (Hoverable) diterima (putusan Horii 10-12): isi tooltip = nama aksesibel pemicu, tanpa
 * informasi tambahan; Esc tetap menutup dan tooltip tetap tampil selama hover/fokus. Bawaan `false` (perilaku lama).
 */
import { TooltipContent, TooltipPortal, TooltipProvider, TooltipRoot, TooltipTrigger } from 'radix-vue'
import { computed, ref, type Directive } from 'vue'

import { fokusDariNavigasi } from './modalitasFokus'

defineOptions({ inheritAttrs: false })

const props = withDefaults(
  defineProps<{
    content: string
    side?: 'top' | 'right' | 'bottom' | 'left'
    /** Jeda (ms) sebelum muncul karena hover; fokus keyboard memunculkannya segera. */
    delay?: number
    disabled?: boolean
    /**
     * Opsional (aditif, MAKE-073 review S4): kendalikan buka/tutup dari pemanggil (`v-model:open`), mis. buka lewat klik di
     * perangkat sentuh. Tanpa prop ini perilaku tetap tak terkendali seperti semula.
     */
    open?: boolean
    /** CR-257: konten tembus klik dan tidak bisa di-hover (lihat docblock). */
    tembus?: boolean
  }>(),
  { side: 'top', delay: 300, disabled: false, open: undefined, tembus: false },
)
const emit = defineEmits<{ 'update:open': [value: boolean] }>()

const bukaSendiri = ref(false)
const terbuka = computed(() => props.open ?? bukaSendiri.value)
let fokusProgram = false

/** Fase capture pada pemicu: berjalan sebelum radix meminta tooltip dibuka karena fokus (sinkron di event yang sama). */
function sebelumFokus(): void {
  fokusProgram = !fokusDariNavigasi()
  queueMicrotask(() => (fokusProgram = false))
}

function ubahBuka(nilai: boolean): void {
  if (nilai && fokusProgram) return
  bukaSendiri.value = nilai
  emit('update:open', nilai)
}

/** CR-257 R1 F-1: pembungkus popper radix ikut `pointer-events: none` (dipanggil saat isi tooltip dirender). */
const vTembus: Directive<HTMLElement, boolean> = {
  mounted(el, { value }) {
    const pembungkus = el.closest<HTMLElement>('[data-radix-popper-content-wrapper]')
    if (value && pembungkus) {
      pembungkus.style.pointerEvents = 'none'
      pembungkus.setAttribute('data-tembus', 'true')
    }
  },
}
</script>

<template>
  <TooltipProvider :delay-duration="delay" :skip-delay-duration="150" :disable-hoverable-content="tembus">
    <TooltipRoot :disabled="disabled || content === ''" :open="terbuka" @update:open="ubahBuka">
      <TooltipTrigger as-child v-bind="$attrs" @focus.capture="sebelumFokus" :data-tooltip="content || undefined">
        <slot />
      </TooltipTrigger>
      <TooltipPortal>
        <TooltipContent
          :side="side"
          :side-offset="6"
          :collision-padding="8"
          class="z-[70] max-w-xs break-words rounded-lg bg-slate-900 px-2.5 py-1.5 text-caption text-white shadow-panel"
          :class="tembus ? '!pointer-events-none' : ''"
          :data-tembus="tembus || undefined"
          data-testid="ui-tooltip"
        >
          <span v-tembus="tembus">{{ content }}</span>
        </TooltipContent>
      </TooltipPortal>
    </TooltipRoot>
  </TooltipProvider>
</template>
