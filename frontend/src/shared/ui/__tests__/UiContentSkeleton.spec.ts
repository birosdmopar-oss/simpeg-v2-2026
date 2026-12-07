/**
 * CR-200 R1 (keputusan Horii 01-12): UiContentSkeleton = pengganti teks "Memuat..." di luar tabel. Region status yang
 * terbaca pembaca layar (label sr-only, aria-busy) dan bentuk blok sesuai varian; blok dekoratif aria-hidden.
 * Juga test statis: tidak ada lagi paragraf yang isinya hanya "Memuat..." / "Memuat …" di komponen .vue.
 */
import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join, relative, resolve } from 'node:path'

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import { UiContentSkeleton } from '..'

describe('UiContentSkeleton (CR-200 R1)', () => {
  it('region status: role status, aria-busy, label default "Memuat data" sr-only; blok aria-hidden', () => {
    const w = mount(UiContentSkeleton)
    const r = w.get('[data-ui="content-skeleton"]')
    expect(r.attributes('role')).toBe('status')
    expect(r.attributes('aria-busy')).toBe('true')
    expect(r.attributes('aria-label')).toBe('Memuat data')
    expect(r.get('.sr-only').text()).toBe('Memuat data')
    for (const b of w.findAll('[data-ui="skeleton"]')) expect(b.attributes('aria-hidden')).toBe('true')
  })

  it('label kustom dipakai untuk aria-label dan teks sr-only', () => {
    const w = mount(UiContentSkeleton, { props: { label: 'Memuat ringkasan' } })
    expect(w.get('[role="status"]').attributes('aria-label')).toBe('Memuat ringkasan')
    expect(w.text()).toBe('Memuat ringkasan')
  })

  it.each([
    ['baris', 3, '[data-ui="skeleton"]', 3],
    ['daftar', 3, '[data-shape="circle"]', 3],
    ['form', 4, '.h-\\[2\\.375rem\\]', 4],
    ['statistik', 4, '.rounded-v5-md', 4],
  ] as const)('varian %s: %i blok utama sesuai bentuk', (varian, _bawaan, pemilih, jumlah) => {
    const w = mount(UiContentSkeleton, { props: { varian } })
    expect(w.get('[role="status"]').attributes('data-varian')).toBe(varian)
    expect(w.findAll(pemilih)).toHaveLength(jumlah)
  })

  it('varian detail: judul + pasangan label/nilai sejumlah `jumlah`', () => {
    const w = mount(UiContentSkeleton, { props: { varian: 'detail', jumlah: 5 } })
    expect(w.findAll('[data-shape="title"]')).toHaveLength(1)
    expect(w.find('dl').exists()).toBe(false)
    expect(w.findAll('[data-skeleton-pasangan] [data-ui="skeleton"]')).toHaveLength(10)
  })

  it('R2 kartu-aksi (Presensi): dua kartu, dua tombol pill, baris ringkasan sejumlah `jumlah`', () => {
    const w = mount(UiContentSkeleton, { props: { varian: 'kartu-aksi', label: 'Memuat status presensi' } })
    expect(w.get('[role="status"]').attributes('aria-label')).toBe('Memuat status presensi')
    expect(w.findAll('[data-skeleton-kartu]')).toHaveLength(2)
    expect(w.findAll('[data-skeleton-tombol]').every((t) => t.classes().includes('rounded-full'))).toBe(true)
    expect(w.findAll('[data-skeleton-tombol]')).toHaveLength(2)
    expect(w.findAll('[data-skeleton-ringkasan]')).toHaveLength(3)
  })

  it('R2 grafik (Laporan): area 280 px seperti UiBarChart, 6 kategori × 2 batang, legenda 2', () => {
    const w = mount(UiContentSkeleton, { props: { varian: 'grafik' } })
    expect(w.find('[data-skeleton-grafik] [class~="h-[17.5rem]"]').exists()).toBe(true)
    const kategori = w.findAll('[data-skeleton-batang]')
    expect(kategori).toHaveLength(6)
    for (const k of kategori) expect(k.findAll('span')).toHaveLength(2)
    expect(w.findAll('[data-skeleton-legenda]')).toHaveLength(2)
  })

  it('R2 pohon (Struktur): simpul akar + `jumlah` anak, masing-masing satu cucu', () => {
    const w = mount(UiContentSkeleton, { props: { varian: 'pohon', jumlah: 4 } })
    expect(w.findAll('[data-skeleton-pohon] [data-skeleton-simpul]')).toHaveLength(1 + 4 * 2)
  })

  it('R2: blok kustom & UiSkeleton memakai warna abu gelap transparan yang sama dan denyut motion-safe; dekorasi aria-hidden', () => {
    for (const varian of ['kartu-aksi', 'grafik', 'pohon'] as const) {
      const w = mount(UiContentSkeleton, { props: { varian } })
      const hias = w.get('[role="status"] > [aria-hidden="true"]')
      const blok = hias.findAll('[class~="motion-safe:animate-pulse"]')
      expect(blok.length).toBeGreaterThan(0)
      for (const b of blok) expect(b.classes()).toContain('bg-[rgb(15_23_42/0.12)]')
    }
  })

  it('atribut pemakai (data-testid, class jarak) diteruskan ke wadah region', () => {
    const w = mount(UiContentSkeleton, { attrs: { 'data-testid': 'x-memuat', class: 'py-6' } })
    expect(w.get('[role="status"]').attributes('data-testid')).toBe('x-memuat')
    expect(w.get('[role="status"]').classes()).toContain('py-6')
  })
})

const SRC = resolve(__dirname, '../../..')
function semuaVue(dir: string): string[] {
  return readdirSync(dir).flatMap((nama) => {
    const p = join(dir, nama)
    if (statSync(p).isDirectory()) return nama === '__tests__' || nama === 'node_modules' ? [] : semuaVue(p)
    return p.endsWith('.vue') ? [p] : []
  })
}

describe('Teks "Memuat..." di luar tabel = skeleton (CR-200 R1)', () => {
  it('tidak ada <p> yang isinya hanya "Memuat… / Memuat X…" di komponen .vue', () => {
    const pola = /<p\b[^>]*>\s*Memuat[^<.…]*(?:\.\.\.|…)\s*<\/p>/
    const sisa = semuaVue(SRC)
      .map((p) => relative(SRC, p).split('\\').join('/'))
      .filter((rel) => pola.test(readFileSync(join(SRC, rel), 'utf-8')))
    expect(sisa).toEqual([])
  })
})
