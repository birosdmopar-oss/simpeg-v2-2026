/**
 * CR-388 (U-19/U-40): wadah gulir tabel (`table-fill … overflow-x-auto`) yang memuat `<table>` tidak boleh ber-padding kiri/kanan/atas.
 * Sel `sticky` berhenti di tepi dalam padding, sehingga isi tabel terlihat di kanan kolom Aksi dan di atas header. Pakai margin.
 * Padding kiri/kanan hanya boleh bila tidak ada kolom yang menempel di samping; padding atas tidak pernah boleh (header sticky).
 */
import { readdirSync, readFileSync } from 'node:fs'
import { join, relative } from 'node:path'

import { describe, expect, it } from 'vitest'

const SRC = join(__dirname, '..', '..')

function vue(dir: string): string[] {
  return readdirSync(dir, { withFileTypes: true }).flatMap((e) => {
    const p = join(dir, e.name)
    return e.isDirectory() ? vue(p) : e.name.endsWith('.vue') ? [p] : []
  })
}

describe('wadah gulir tabel', () => {
  it('tidak memakai padding di sisi tempat sel sticky menempel', () => {
    const salah: string[] = []
    let diperiksa = 0
    for (const f of vue(SRC)) {
      const isi = readFileSync(f, 'utf8')
      for (const m of isi.matchAll(/<div[^>]*?\sclass="([^"]*\btable-fill\b[^"]*)"[^>]*>\s*(?:<!--[\s\S]*?-->\s*)*<table/g)) {
        diperiksa++
        if (m[1]!.split(/\s+/).some((k) => (/sticky (left|right)-0/.test(isi) ? /^(p|px|pr|pl|pt|py)-/ : /^(p|pt|py)-/).test(k))) salah.push(`${relative(SRC, f)}: ${m[1]}`)
      }
    }
    expect(diperiksa).toBeGreaterThan(10)
    expect(salah).toEqual([])
  })
})
