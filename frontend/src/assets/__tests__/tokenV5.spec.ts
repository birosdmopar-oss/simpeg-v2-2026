/**
 * CR-194 (izin #26.1) — fondasi token V5 global: nilai token brand/accent/link, Inter sebagai font global self-host
 * (tanpa Google Fonts), kontras pasangan warna utama >= 4,5:1 (WCAG AA), dan material kaca + latar ambient beserta
 * fallback-nya di main.css. jsdom tidak menghitung tampilan, jadi yang dikunci adalah nilai token dan teks aturan.
 */
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { pathToFileURL } from 'node:url'

import { describe, expect, it } from 'vitest'

const akar = resolve(__dirname, '../../..')
const baca = (rel: string): string => readFileSync(resolve(akar, rel), 'utf-8')

type Warna = string | Record<string, string>
interface Tema {
  colors: Record<string, Record<string, Warna>>
  fontFamily: Record<string, string[]>
  borderRadius: Record<string, string>
  boxShadow: Record<string, string>
}

async function tema(): Promise<Tema> {
  const mod = (await import(/* @vite-ignore */ pathToFileURL(resolve(akar, 'tailwind.config.js')).href)) as {
    default: { theme: { extend: Tema } }
  }
  return mod.default.theme.extend
}

const nilai = (w: Warna | undefined): string => (typeof w === 'string' ? w : (w?.DEFAULT ?? '')).toUpperCase()

/** Kontras WCAG 2.x dua warna heks `#rrggbb` (pola statusPresensi.spec.ts). */
function kontras(a: string, b: string): number {
  const lum = (h: string): number => {
    const c = [1, 3, 5].map((i) => Number.parseInt(h.slice(i, i + 2), 16) / 255).map((x) => (x <= 0.03928 ? x / 12.92 : ((x + 0.055) / 1.055) ** 2.4))
    return 0.2126 * c[0]! + 0.7152 * c[1]! + 0.0722 * c[2]!
  }
  const [t, g] = [lum(a), lum(b)].sort((x, y) => y - x)
  return (t! + 0.05) / (g! + 0.05)
}

/** Warna `fg` dengan opasitas `alpha` di atas `bg` (utilitas Tailwind `/NN`), sebagai heks. */
function campur(fg: string, alpha: number, bg = '#FFFFFF'): string {
  const ch = (h: string, i: number): number => Number.parseInt(h.slice(i, i + 2), 16)
  return `#${[1, 3, 5].map((i) => Math.round(ch(fg, i) * alpha + ch(bg, i) * (1 - alpha)).toString(16).padStart(2, '0')).join('')}`
}

describe('token V5 global (CR-194)', () => {
  it('R1: warna semantik = nilai V5 (DEFAULT / soft = subtle / strong)', async () => {
    const w = (await tema()).colors
    expect(w.success).toEqual({ DEFAULT: '#22A06B', soft: '#E6F7EF', strong: '#11774A' })
    expect(w.warning).toEqual({ DEFAULT: '#F59E0B', soft: '#FEF4E2', strong: '#8A5208' })
    expect(w.danger).toEqual({ DEFAULT: '#D70015', soft: '#FDECEE', strong: '#A50011' })
    expect(w.info).toEqual({ DEFAULT: '#1593C9', soft: '#E6F4FB', strong: '#0B6690' })
    const v5 = w.v5!
    expect(v5.text).toMatchObject({ DEFAULT: '#1D1D1F', secondary: '#48484D', muted: '#636369' })
  })

  it.each([
    ['badge/notice success: strong di atas soft', '#11774A', '#E6F7EF'],
    ['badge/notice warning: strong di atas soft', '#8A5208', '#FEF4E2'],
    ['badge/notice danger: strong di atas soft', '#A50011', '#FDECEE'],
    ['badge/notice info: strong di atas soft', '#0B6690', '#E6F4FB'],
    ['tombol solid error: putih di atas danger', '#FFFFFF', '#D70015'],
    ['tombol solid error hover/pressed: putih di atas danger-strong', '#FFFFFF', '#A50011'],
    ['tombol solid success: putih di atas success-strong', '#FFFFFF', '#11774A'],
    ['tombol solid success hover: putih di atas success-strong/90', '#FFFFFF', campur('#11774A', 0.9)],
    ['tombol solid warning: putih di atas warning-strong', '#FFFFFF', '#8A5208'],
    ['tombol solid warning hover: putih di atas warning-strong/90', '#FFFFFF', campur('#8A5208', 0.9)],
    ['tombol solid info: putih di atas info-strong', '#FFFFFF', '#0B6690'],
    ['tombol solid info hover: putih di atas info-strong/90', '#FFFFFF', campur('#0B6690', 0.9)],
    ['tombol outline/ghost error: danger di atas putih', '#D70015', '#FFFFFF'],
    ['tombol soft error: danger di atas danger-soft', '#D70015', '#FDECEE'],
    ['pagination halaman berikutnya: navy di atas tertiary/10', '#2D3F9A', campur('#4560E6', 0.1)],
    ['pagination halaman berikutnya hover: navy di atas tertiary/15', '#2D3F9A', campur('#4560E6', 0.15)],
    ['teks dasar body #1D1D1F di atas slate-50', '#1D1D1F', '#F8FAFC'],
  ])('R1 kontras %s >= 4,5:1', (_n, a, b) => {
    expect(kontras(a, b)).toBeGreaterThanOrEqual(4.5)
  })

  it.each([
    ['tombol solid warning: teks gelap di atas amber', '#1D1D1F', '#F59E0B'],
    ['tombol accent outline/ghost: oranye di atas putih', '#B85A00', '#FFFFFF'],
    ['tombol accent soft: accent-hover di atas accent/10', '#9E4D00', campur('#B85A00', 0.1)],
    ['tombol accent soft hover: accent-hover di atas accent/15', '#9E4D00', campur('#B85A00', 0.15)],
    ['tombol accent hover: putih di atas accent-hover', '#FFFFFF', '#9E4D00'],
    ['tombol primary outline/ghost: navy di atas putih', '#2D3F9A', '#FFFFFF'],
    ['tombol primary soft hover: navy di atas primary/15', '#2D3F9A', campur('#2D3F9A', 0.15)],
    ['tombol secondary: teks gelap di atas abu 12% (di atas putih)', '#1D1D1F', campur('#787880', 0.12)],
    ['badge netral: teks secondary di atas abu 12%', '#48484D', campur('#787880', 0.12)],
    ['helper galat field stacked: danger di atas putih', '#D70015', '#FFFFFF'],
    ['tab pill aktif: navy di atas primary-subtle', '#2D3F9A', '#EEF1FE'],
    ['tab garis aktif: biru aktif di atas putih', '#4560E6', '#FFFFFF'],
    ['item menu ⋮ tersorot: teks di atas primary-subtle', '#1D1D1F', '#EEF1FE'],
    ['item menu ⋮ Hapus tersorot: danger di atas danger-soft', '#D70015', '#FDECEE'],
    ['state message no-permission: warning-strong di atas soft', '#8A5208', '#FEF4E2'],
    ['stepper warning selesai: teks gelap di atas amber', '#1D1D1F', '#F59E0B'],
    ['stepper info selesai: putih di atas info-strong', '#FFFFFF', '#0B6690'],
  ])('CR-195 kontras %s >= 4,5:1', (_n, a, b) => {
    expect(kontras(a, b)).toBeGreaterThanOrEqual(4.5)
  })

  it('R1: cincin logo sidebar (elemen non-teks) biru aktif di atas panel putih >= 3:1', () => {
    expect(kontras('#4560E6', '#FFFFFF')).toBeGreaterThanOrEqual(3)
  })

  it('brand.* memakai nilai V5: primary navy (+hover/pressed), tertiary biru aktif, secondary primary-subtle, link, accent', async () => {
    const brand = (await tema()).colors.brand!
    expect(nilai(brand.primary)).toBe('#2D3F9A')
    expect(brand.primary).toMatchObject({ hover: '#3A52CC', pressed: '#22348B' })
    expect(nilai(brand.tertiary)).toBe('#4560E6')
    expect(nilai(brand.secondary)).toBe('#EEF1FE')
    expect(nilai(brand.link)).toBe('#3D58D8')
    expect(nilai(brand.accent)).toBe('#B85A00')
    expect(brand.accent).toMatchObject({ hover: '#9E4D00' })
  })

  it('token yang tidak termasuk CR-194 tetap: status presensi dan legacy', async () => {
    const warna = (await tema()).colors
    expect(nilai(warna.legacy!.primary)).toBe('#1A237E')
    expect(nilai(warna.status!.kuning)).toBe('#8A5B00')
  })

  it('fontFamily.sans = Inter (self-host), font-v5 tetap alias yang sama; radius pill tersedia', async () => {
    const t = await tema()
    expect(t.fontFamily.sans![0]).toBe('"Inter Variable"')
    expect(t.fontFamily.sans).not.toContain('"Public Sans"')
    expect(t.fontFamily.v5).toEqual(t.fontFamily.sans)
    expect(t.borderRadius['v5-pill']).toBe('999px')
    expect(Object.keys(t.boxShadow)).toEqual(expect.arrayContaining(['v5-button-accent', 'v5-glass-thin', 'v5-glass-regular', 'v5-glass-thick']))
  })

  it('font diimpor global di main.ts; index.html tanpa Google Fonts', () => {
    expect(baca('src/main.ts')).toContain("import '@fontsource-variable/inter'")
    const html = baca('index.html')
    expect(html).not.toMatch(/fonts\.googleapis\.com|fonts\.gstatic\.com/)
    expect(html).not.toContain('Public+Sans')
    expect(baca('src/features/auth/components/AuthCardLayout.vue')).not.toContain("import '@fontsource-variable/inter'")
  })

  it.each([
    ['teks putih di atas navy primary', '#FFFFFF', '#2D3F9A'],
    ['teks putih di atas primary hover', '#FFFFFF', '#3A52CC'],
    ['tautan #3D58D8 di atas putih', '#3D58D8', '#FFFFFF'],
    ['tautan #3D58D8 di atas surface/page', '#3D58D8', '#EEF1F8'],
    ['teks putih di atas biru aktif (pagination/pilihan)', '#FFFFFF', '#4560E6'],
    ['teks navy di atas primary-subtle (tab pill aktif)', '#2D3F9A', '#EEF1FE'],
    ['teks putih di atas accent', '#FFFFFF', '#B85A00'],
  ])('kontras %s >= 4,5:1', (_n, a, b) => {
    expect(kontras(a, b)).toBeGreaterThanOrEqual(4.5)
  })

  it('main.css: material kaca thin/regular/thick + latar ambient, dengan fallback tanpa backdrop-filter, reduced transparency, forced colors', () => {
    const css = baca('src/assets/main.css')
    for (const k of ['.glass-thin', '.glass-regular', '.glass-thick', '.ambient-v5']) expect(css).toContain(k)
    expect(css).toContain('backdrop-filter: blur(16px) saturate(1.2)')
    expect(css).toContain('backdrop-filter: blur(28px) saturate(1.2)')
    expect(css).toContain('backdrop-filter: blur(44px) saturate(1.2)')
    expect(css).toContain('@supports not ((backdrop-filter: blur(1px)) or (-webkit-backdrop-filter: blur(1px)))')
    expect(css).toContain('@media (prefers-reduced-transparency: reduce)')
    expect(css).toContain('@media (forced-colors: active)')
    expect(css).not.toMatch(/Public Sans|googleapis/)
  })

  it('CR-201: latar ambient = 4 bercak Figma (biru, teal, orchid, peach) di atas #eef1f8, fixed; mati pada reduced transparency & forced colors', () => {
    const css = baca('src/assets/main.css')
    // CR-202: aturan latar dipakai bersama .ambient-v5 dan .navbar-sela; gradien di satu custom property.
    const aturan = css.match(/\.ambient-v5,\s*\.navbar-sela \{[^}]*\}/)?.[0] ?? ''
    expect(aturan).toContain('background-color: #eef1f8')
    expect(aturan).toContain('background-image: var(--ambient-v5-gambar)')
    expect(aturan).toContain('background-attachment: fixed')
    const gambar = css.match(/--ambient-v5-gambar:[^;]*;/)?.[0] ?? ''
    const bercak = [...gambar.matchAll(/radial-gradient\([^)]*?at ([\d.]+)% ([\d.]+)%, (#[0-9a-f]{6})/g)].map((m) => [m[3], Number(m[1]), Number(m[2])])
    expect(bercak).toEqual([
      ['#c9daff', 12, 14], // biru kiri atas
      ['#cdefea', 68, 8], // teal atas tengah-kanan
      ['#e5dbfe', 40, 72], // orchid bawah tengah-kiri
      ['#fedfc6', 96, 92], // peach kanan bawah
    ])
    // Nilai gradien hanya ada sekali (tanpa duplikasi).
    expect(css.match(/radial-gradient\(42% 52% at 12% 14%/g)).toHaveLength(1)
    for (const media of ['@media (prefers-reduced-transparency: reduce)', '@media (forced-colors: active)']) {
      // Blok @media bisa muncul lebih dari sekali; salah satunya wajib mematikan gambar latar ambient DAN sela navbar.
      const blok = css.split(media).slice(1).map((b) => b.slice(0, b.search(/\r?\n {2}\}\r?\n/)))
      expect(blok.some((b) => /\.ambient-v5,\s*\.navbar-sela \{\s*background-image: none;/.test(b)), media).toBe(true)
    }
  })

  it('CR-202: .navbar-sela tanpa tint seragam (sumber pita pucat); mask pudar bawah tetap; Safari iOS kembali ke tint CR-196', () => {
    const css = baca('src/assets/main.css')
    const sela = [...css.matchAll(/(?<!,\r?)\n {2}\.navbar-sela \{[^}]*\}/g)].map((m) => m[0])
    // Aturan khusus .navbar-sela (bukan daftar selektor bersama .ambient-v5) hanya satu.
    expect(sela).toHaveLength(1)
    expect(sela[0]).toContain('mask-image: linear-gradient(to bottom, #000 calc(100% - 0.75rem), transparent)')
    expect(sela[0]).not.toMatch(/background-color|backdrop-filter/)
    const ios = css.slice(css.indexOf('@supports (-webkit-touch-callout: none)'))
    expect(ios.slice(0, ios.search(/\r?\n {2}\}\r?\n/))).toMatch(/\.navbar-sela \{\s*background-image: none;\s*background-color: rgb\(238 241 248 \/ 0\.72\);/)
  })

  it('CR-201: tautan breadcrumb (brand-primary + pressed), teks, dan teks sekunder V5 >= 4,5:1 di atas setiap bercak terpekat (warna penuh)', async () => {
    const w = (await tema()).colors
    const primer = w.brand!.primary as Record<string, string>
    const teks = w.v5!.text as Record<string, string>
    expect(primer.DEFAULT!.toUpperCase()).toBe('#2D3F9A')
    for (const latar of ['#C9DAFF', '#CDEFEA', '#E5DBFE', '#FEDFC6', '#EEF1F8']) {
      expect(kontras(primer.DEFAULT!.toUpperCase(), latar), `link di ${latar}`).toBeGreaterThanOrEqual(4.5)
      expect(kontras(primer.pressed!.toUpperCase(), latar), `link pressed di ${latar}`).toBeGreaterThanOrEqual(4.5)
      expect(kontras(teks.DEFAULT!.toUpperCase(), latar), `teks di ${latar}`).toBeGreaterThanOrEqual(4.5)
      expect(kontras(teks.secondary!.toUpperCase(), latar), `teks sekunder di ${latar}`).toBeGreaterThanOrEqual(4.5)
    }
    // #3D58D8 (brand-link) TIDAK lolos di atas bercak biru — alasan breadcrumb tidak memakainya.
    expect(kontras('#3D58D8', '#C9DAFF')).toBeLessThan(4.5)
  })
})
