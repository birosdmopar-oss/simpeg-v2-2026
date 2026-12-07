/**
 * CR-220 (putusan Horii 03-12, opsi 4): penjaga skala tampilan 90%. Desktop (≥ 1024 px) memakai `html { font-size: 90% }`,
 * jadi ukuran harus dalam rem/token supaya ikut mengecil. Test ini gagal bila kelas Tailwind arbitrer ber-px (`text-[13px]`,
 * `h-[38px]`, `max-w-[480px]`, …) masuk lagi ke `src` di luar daftar pengecualian. Ganti dengan rem (px / 16) atau token.
 *
 * Pengecualian yang sengaja tetap px (tidak berkaitan dengan skala / tidak terlihat bedanya):
 * - garis & efek: `border-*`, `ring-*`, `outline-*`, `divide-*`, `stroke-*`, `shadow-*`, `drop-shadow-*`,
 *   `blur-*`, `backdrop-blur-*`;
 * - `tracking-[…px]` (letter-spacing sub-piksel, selisih < 0,1 px);
 * - varian breakpoint `min-[Npx]:` / `max-[Npx]:` (breakpoint sengaja tidak digeser).
 * Di luar kelas: bayangan & scrollbar di `assets/main.css` / `tailwind.config.js`, ukuran di JS dari `getBoundingClientRect`,
 * dan gaya jendela popup terpisah `kepegawaian/arsip.popup.ts` (dokumen sendiri, tanpa skala 90%).
 */
import { readdirSync, readFileSync } from 'node:fs'
import { join, relative } from 'node:path'

import { describe, expect, it } from 'vitest'

const SRC = join(__dirname, '..', '..')
const mainCss = readFileSync(join(SRC, 'assets', 'main.css'), 'utf8')
const tailwindConfig = readFileSync(join(SRC, '..', 'tailwind.config.js'), 'utf8')
const TETAP = /^(border|border-[trblxy]|backdrop-blur|blur|shadow|drop-shadow|ring|ring-offset|outline|outline-offset|tracking|divide-[xy]|stroke)$/
const KELAS_PX = /([a-z][a-z0-9-]*)-\[([^\]\s'"`\\]*?\d(?:\.\d+)?px[^\]\s'"`\\]*)\](:?)/g

function berkas(dir: string): string[] {
  return readdirSync(dir, { withFileTypes: true }).flatMap((e) => {
    const p = join(dir, e.name)
    if (e.isDirectory()) return e.name === '__tests__' ? [] : berkas(p)
    return /\.(vue|ts)$/.test(e.name) ? [p] : []
  })
}

/** Kelas [Npx] yang dilarang di satu teks sumber. */
export function kelasPxTerlarang(teks: string): string[] {
  const hasil: string[] = []
  for (const m of teks.matchAll(KELAS_PX)) {
    const [utuh, util, , titikDua] = m
    if (titikDua === ':' || TETAP.test(util!)) continue
    hasil.push(utuh)
  }
  return hasil
}

describe('CR-220 skala 90%: tanpa kelas [Npx] di luar pengecualian', () => {
  it('pendeteksi: menangkap text/h/w/leading ber-px, melewati pengecualian & varian breakpoint', () => {
    expect(kelasPxTerlarang('class="text-[13px] h-[38px] max-w-[480px] leading-[22px] grid-cols-[180px_1fr]"')).toEqual([
      'text-[13px]',
      'h-[38px]',
      'max-w-[480px]',
      'leading-[22px]',
      'grid-cols-[180px_1fr]',
    ])
    expect(kelasPxTerlarang('class="border-[1.5px] tracking-[-0.05px] backdrop-blur-[6px] min-[480px]:text-[0.8125rem] h-[2.375rem]"')).toEqual([])
  })

  it('seluruh .vue/.ts di src (tanpa __tests__) bebas kelas [Npx] terlarang', () => {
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
