/**
 * CR-220 (putusan Horii 03-12, opsi 4): penjaga skala tampilan 90%. Desktop (≥ 1024 px) memakai `html { font-size: 90% }`,
 * jadi ukuran harus dalam rem/token supaya ikut mengecil. Test ini gagal bila ukuran ber-px masuk lagi ke `src`:
 * - kelas Tailwind arbitrer ber-px (`text-[13px]`, `h-[38px]`, `max-w-[480px]`, …);
 * - properti arbitrer ber-px (`[width:20px]`, `[margin-top:4px]`) — R1;
 * - px di binding `:style` template (`:style="{ height: `${n}px` }"`) — R1.
 * Ganti dengan rem (px / 16) atau token.
 *
 * Pengecualian yang sengaja tetap px (tidak berkaitan dengan skala / tidak terlihat bedanya):
 * - garis: `border-*`, `ring-*`, `ring-offset-*`, `outline-*`, `outline-offset-*`, `divide-*`, `stroke-*` — HANYA ≤ 3px (R1);
 * - efek: `shadow-*`, `drop-shadow-*`, `blur-*`, `backdrop-blur-*` (berapa pun);
 * - `tracking-[…px]` (letter-spacing sub-piksel, selisih < 0,1 px);
 * - varian breakpoint `min-[Npx]:` / `max-[Npx]:` (breakpoint sengaja tidak digeser).
 * Di luar pemeriksaan otomatis (celah yang dicatat, diperiksa saat review):
 * - blok `<style>` komponen dan `assets/main.css` (bayangan, scrollbar, blur kaca, border tipis);
 * - atribut ukuran SVG (`width`/`height`/`stroke-width` di dalam `<svg>` ber-`viewBox`; ukuran tampil SVG ikon memakai
 *   kelas rem `h-*`/`w-*`, dan `VanyaAvatar` memakai `style` rem);
 * - ukuran di JS dari `getBoundingClientRect` (sudah px nyata), `VanyaAvatar :size` (angka px skala 100% yang diubah ke rem);
 * - gaya jendela popup terpisah `kepegawaian/arsip.popup.ts` (dokumen sendiri, tanpa skala 90%).
 */
import { readdirSync, readFileSync } from 'node:fs'
import { join, relative } from 'node:path'

import { describe, expect, it } from 'vitest'

const SRC = join(__dirname, '..', '..')
const mainCss = readFileSync(join(SRC, 'assets', 'main.css'), 'utf8')
const tailwindConfig = readFileSync(join(SRC, '..', 'tailwind.config.js'), 'utf8')
/** Garis: boleh px, tetapi hanya ≤ 3px. */
const GARIS = /^(border|border-[trblxy]|ring|ring-offset|outline|outline-offset|divide-[xy]|stroke)$/
/** Efek & letter-spacing: boleh px berapa pun. */
const EFEK = /^(backdrop-blur|blur|shadow|drop-shadow|tracking)$/
const KELAS_PX = /([a-z][a-z0-9-]*)-\[([^\]\s'"`\\]*?\d(?:\.\d+)?px[^\]\s'"`\\]*)\](:?)/g
/** Properti arbitrer Tailwind `[prop:…px]` (bukan varian `[&…]`). */
const PROPERTI_PX = /(?<![a-z0-9-])\[([a-z-]+):([^\]\s'"`\\]*?\d(?:\.\d+)?px[^\]\s'"`\\]*)\]/g
/** Binding `:style` / `v-bind:style` yang memuat px (literal `12px` atau templat `${n}px`). */
const STYLE_PX = /(?:^|\s)(?::|v-bind:)style="([^"]*?(?:\d|\})px[^"]*)"/g

function berkas(dir: string): string[] {
  return readdirSync(dir, { withFileTypes: true }).flatMap((e) => {
    const p = join(dir, e.name)
    if (e.isDirectory()) return e.name === '__tests__' ? [] : berkas(p)
    return /\.(vue|ts)$/.test(e.name) ? [p] : []
  })
}

function nilaiPxMaks(isi: string): number {
  return Math.max(...[...isi.matchAll(/(-?\d*\.?\d+)px/g)].map((m) => Math.abs(Number(m[1]))))
}

/** Ukuran ber-px yang dilarang di satu teks sumber. */
export function kelasPxTerlarang(teks: string): string[] {
  const hasil: string[] = []
  for (const m of teks.matchAll(KELAS_PX)) {
    const [utuh, util, isi, titikDua] = m
    if (titikDua === ':') continue // varian breakpoint
    if (EFEK.test(util!)) continue
    if (GARIS.test(util!) && nilaiPxMaks(isi!) <= 3) continue
    hasil.push(utuh)
  }
  for (const m of teks.matchAll(PROPERTI_PX)) hasil.push(m[0])
  for (const m of teks.matchAll(STYLE_PX)) hasil.push(`:style="${m[1]}"`)
  return hasil
}

describe('CR-220 skala 90%: tanpa ukuran px di luar pengecualian', () => {
  it('pendeteksi: menangkap text/h/w/leading ber-px, melewati pengecualian & varian breakpoint', () => {
    expect(kelasPxTerlarang('class="text-[13px] h-[38px] max-w-[480px] leading-[22px] grid-cols-[180px_1fr]"')).toEqual([
      'text-[13px]',
      'h-[38px]',
      'max-w-[480px]',
      'leading-[22px]',
      'grid-cols-[180px_1fr]',
    ])
    expect(kelasPxTerlarang('class="border-[1.5px] ring-[3px] tracking-[-0.05px] backdrop-blur-[6px] min-[480px]:text-[0.8125rem] h-[2.375rem]"')).toEqual([])
  })

  it('R1: garis > 3px, properti arbitrer [prop:…px], dan px di :style ikut tertangkap', () => {
    expect(kelasPxTerlarang('class="border-[4px] outline-offset-[6px] [width:20px] [margin-top:4px] [&>svg]:h-4"')).toEqual([
      'border-[4px]',
      'outline-offset-[6px]',
      '[width:20px]',
      '[margin-top:4px]',
    ])
    expect(kelasPxTerlarang('<div :style="{ height: `${tinggi}px` }"></div>')).toEqual(['<div :style="{ height: `${tinggi}px` }"></div>'.match(/:style="([^"]*)"/)![0]])
    expect(kelasPxTerlarang('<p :style="{ width: \'12px\' }"></p><p :style="{ width: `${n / 16}rem` }"></p>')).toHaveLength(1)
  })

  it('seluruh .vue/.ts di src (tanpa __tests__) bebas ukuran px terlarang', () => {
    const temuan = berkas(SRC).flatMap((f) => kelasPxTerlarang(readFileSync(f, 'utf8')).map((k) => `${relative(SRC, f)}: ${k}`))
    expect(temuan).toEqual([])
  })

  it('root font 90% hanya di desktop (≥ 1024 px), dalam persen; tanpa CSS zoom', () => {
    const css = mainCss.replace(/\/\*[\s\S]*?\*\//g, '')
    expect(css).toMatch(/@media \(min-width: 1024px\) \{\s*html \{[^}]*font-size: 90%;/)
    expect(css).not.toMatch(/\bzoom\s*:/)
  })

  it('radius V5 dalam rem (ikut skala); pill tetap 999px', () => {
    for (const k of ['v5-sm', 'v5-md', 'v5-lg', 'v5-xl', 'v5-2xl']) expect(tailwindConfig).toMatch(new RegExp(`'${k}': '[0-9.]+rem'`))
  })
})

describe('CR-220 R1: komponen yang terdampak skala 90%', () => {
  it('UiChip: tombol hapus h-7 w-7 (28 px → 25,2 px di skala 90%, ≥ 24 px WCAG 2.5.8) tanpa menambah tinggi chip (-my-1)', async () => {
    const { mount } = await import('@vue/test-utils')
    const { default: UiChip } = await import('../ui/UiChip.vue')
    const w = mount(UiChip, { props: { label: 'Status: Aktif', removable: true } })
    expect(w.get('[data-ui="chip-remove"]').classes()).toEqual(expect.arrayContaining(['h-7', 'w-7', '-my-1']))
  })

  it.each([28, 40, 58])('VanyaAvatar size %i → ukuran rem lewat style (ikut skala, tidak terpotong wadah rem)', async (size) => {
    const { mount } = await import('@vue/test-utils')
    const { default: VanyaAvatar } = await import('@/features/halo-simpeg/chatbot/components/widget/VanyaAvatar.vue')
    const svg = mount(VanyaAvatar, { props: { size } }).get('svg')
    expect(svg.attributes('width')).toBeUndefined()
    expect(svg.attributes('height')).toBeUndefined()
    expect(svg.attributes('style')).toContain(`width: ${size / 16}rem`)
    expect(svg.attributes('style')).toContain(`height: ${size / 16}rem`)
  })
})
