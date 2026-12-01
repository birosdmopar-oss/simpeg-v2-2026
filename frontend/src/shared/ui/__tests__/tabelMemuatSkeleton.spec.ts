/**
 * CR-200 (C, diminta Horii 01-12): tabel yang sedang memuat menampilkan UiTableSkeleton (region status "Memuat data"),
 * bukan satu baris teks "Memuat..." / "Memuat…". Test statis atas seluruh komponen .vue agar pola lama tidak kembali.
 * Teks "Memuat" di luar tabel (paragraf, placeholder dropdown) di luar cakupan.
 */
import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join, relative, resolve } from 'node:path'

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import { UiTableSkeleton } from '..'

const SRC = resolve(__dirname, '../../..')
/**
 * Sementara: dua halaman ini sudah memakai skeleton di CR-199 (branch terpisah). Hapus dari daftar ini sesudah CR-199
 * masuk main dan di-merge ke branch CR-200.
 */
const MENUNGGU_CR199 = new Set(['features/master-data/views/HariLiburView.vue', 'features/master-data/views/WebConfigView.vue'])

function semuaVue(dir: string): string[] {
  return readdirSync(dir).flatMap((nama) => {
    const p = join(dir, nama)
    if (statSync(p).isDirectory()) return nama === '__tests__' || nama === 'node_modules' ? [] : semuaVue(p)
    return p.endsWith('.vue') ? [p] : []
  })
}

describe('Tabel memuat = skeleton (CR-200 C)', () => {
  it('tidak ada sel tabel berisi teks "Memuat..." / "Memuat…" di komponen .vue', () => {
    const pola = /<td\b[^>]*>\s*Memuat(?:\.\.\.|…)\s*<\/td>/
    const sisa = semuaVue(SRC)
      .map((p) => relative(SRC, p).split('\\').join('/'))
      .filter((rel) => !MENUNGGU_CR199.has(rel) && pola.test(readFileSync(join(SRC, rel), 'utf-8')))
    expect(sisa).toEqual([])
  })

  it('UiTableSkeleton = region status yang terbaca pembaca layar ("Memuat data"), aria-busy', () => {
    const w = mount(UiTableSkeleton, { props: { rows: 6, cols: 5 } })
    const region = w.get('[data-ui="table-skeleton"]')
    expect(region.attributes('role')).toBe('status')
    expect(region.attributes('aria-busy')).toBe('true')
    expect(region.text()).toContain('Memuat data')
    expect(w.findAll('[data-skeleton-row]')).toHaveLength(6)
  })
})
