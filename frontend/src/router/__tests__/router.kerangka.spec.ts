/**
 * CR-310 — layout rute induk: setiap rute berlogin adalah anak `AppLayout` (kerangka dipasang sekali), dan rute di
 * `RUTE_TANPA_KERANGKA` tetap di luar. Penjaga dua arah terhadap isi halaman: halaman di bawah layout memang memakai
 * `<RedesignShell>` (langsung atau lewat satu komponen pembungkus), dan halaman di luar layout tidak — supaya rute baru
 * tidak diam-diam mendapat/kehilangan kerangka.
 */
import { describe, expect, it } from 'vitest'

import router, { PATH_LAYOUT, routes, RUTE_TANPA_KERANGKA } from '@/router'

const sumber = import.meta.glob('/src/**/*.vue', { query: '?raw', import: 'default', eager: true }) as Record<string, string>

const direktori = (berkas: string): string => berkas.slice(0, berkas.lastIndexOf('/'))
function selesaikan(dari: string, impor: string): string {
  if (impor.startsWith('@/')) return `/src/${impor.slice(2)}`
  const bagian = direktori(dari).split('/')
  for (const p of impor.split('/')) {
    if (p === '..') bagian.pop()
    else if (p !== '.') bagian.push(p)
  }
  return bagian.join('/')
}

const langsung = (berkas: string): boolean => (sumber[berkas] ?? '').includes('<RedesignShell')
/** Memakai kerangka langsung, atau merender komponen `.vue` yang memakainya (mis. `TbPage` → `StudiListPage`). */
function pakaiKerangka(berkas: string): boolean {
  if (langsung(berkas)) return true
  const impor = [...(sumber[berkas] ?? '').matchAll(/from '((?:\.{1,2}\/|@\/)[^']+\.vue)'/g)].map((m) => selesaikan(berkas, m[1]!))
  return impor.some(langsung)
}

/** Rute bernama yang punya komponen halaman (pemuat malas memuat path berkasnya). */
const halaman = router
  .getRoutes()
  .filter((r) => typeof r.name === 'string' && r.components?.default !== undefined)
  .map((r) => ({ nama: r.name as string, berkas: /"(\/src\/[^"]+\.vue)"/.exec(String(r.components!.default))?.[1] ?? '' }))

/** Susunan rute: satu layout tanpa nama di urutan pertama, anak-anaknya = rute berkerangka; sisanya rute tingkat atas. */
const layout = routes[0]!
const namaAnak = (layout.children ?? []).map((r) => r.name).filter((n): n is string => typeof n === 'string')
// Rute pengalih (`redirect`, tanpa komponen) juga di tingkat atas; yang dihitung di sini hanya rute berhalaman.
const namaAtas = routes.slice(1).filter((r) => r.redirect === undefined).map((r) => r.name).filter((n): n is string => typeof n === 'string')

describe('router — layout rute induk kerangka aplikasi (CR-310)', () => {
  it('setiap halaman terpetakan ke berkas sumbernya (penjaga test ini sendiri)', () => {
    expect(halaman.length).toBeGreaterThan(50)
    for (const h of halaman) expect(sumber[h.berkas], `${h.nama} → ${h.berkas}`).toBeTypeOf('string')
  })

  it('rute tanpa kerangka persis daftar RUTE_TANPA_KERANGKA dan semuanya terdaftar', () => {
    expect([...namaAtas].sort()).toEqual([...RUTE_TANPA_KERANGKA].sort())
    expect(halaman.filter((h) => !namaAnak.includes(h.nama)).map((h) => h.nama).sort()).toEqual([...RUTE_TANPA_KERANGKA].sort())
  })

  it('halaman di bawah layout (AppLayout tanpa nama/meta) memang memakai <RedesignShell>', () => {
    const diDalam = halaman.filter((h) => !RUTE_TANPA_KERANGKA.includes(h.nama))
    expect(diDalam.length).toBeGreaterThan(50)
    expect([layout.path, layout.name, layout.meta]).toEqual([PATH_LAYOUT, undefined, undefined])
    for (const h of diDalam) {
      expect(namaAnak, h.nama).toContain(h.nama)
      expect(pakaiKerangka(h.berkas), `${h.nama} (${h.berkas}) di bawah layout tetapi tidak memakai <RedesignShell>`).toBe(true)
    }
  })

  it('halaman di luar layout tidak memakai <RedesignShell> (tidak ada kerangka ganda/yatim)', () => {
    for (const h of halaman.filter((x) => RUTE_TANPA_KERANGKA.includes(x.nama))) {
      expect(pakaiKerangka(h.berkas), `${h.nama} (${h.berkas})`).toBe(false)
    }
  })

  it('URL, nama rute, dan meta tidak berubah: rute anak tetap rute yang cocok terakhir', () => {
    const beranda = router.resolve('/')
    expect([beranda.name, beranda.meta.title, beranda.matched.length]).toEqual(['home', 'Beranda', 2])
    expect(router.resolve('/login').matched.length).toBe(1)
    const pegawai = router.resolve('/pegawai')
    expect(pegawai.name).toBe('pegawai-list')
    expect(pegawai.meta.roles).toBeDefined()
    expect(router.resolve('/login').meta.requiresAuth).toBe(false)
    // CR-376 (K-12): alamat yang salah = halaman "tidak ditemukan" di dalam kerangka, bukan pengalihan ke Beranda.
    const salah = router.resolve('/tidak-ada-halaman')
    expect([salah.name, salah.matched.length, salah.matched.at(-1)?.redirect]).toEqual(['not-found', 2, undefined])
  })

  it('path layout bukan path Beranda (RouterLink Beranda tidak aktif di semua halaman) dan dialihkan ke Beranda bila dibuka langsung', () => {
    expect(PATH_LAYOUT).not.toBe('/')
    expect(router.resolve(PATH_LAYOUT).matched.at(-1)?.redirect).toEqual({ name: 'home' })
    // Induk rute Beranda adalah layout, tetapi path-nya berbeda dari path Beranda.
    expect(router.resolve('/').matched.map((m) => m.path)).toEqual([PATH_LAYOUT, '/'])
  })
})
