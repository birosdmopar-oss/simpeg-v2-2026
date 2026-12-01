/**
 * CR-198 (K2, U5) — peta grup menu Master Data dibandingkan dengan sumber kebenaran backend (Config\MasterData).
 * Berkas backend dibaca relatif terhadap root monorepo (job frontend CI men-checkout seluruh repo). Bila berkas tidak
 * ditemukan, test GAGAL dengan pesan jelas (tidak dilewati).
 */
import { existsSync, readFileSync } from 'node:fs'
import { resolve } from 'node:path'

import { describe, expect, it } from 'vitest'

import { GRUP_LAINNYA, kelompokkanMaster, MASTER_GRUP, MASTER_LAINNYA } from '../masterGroups'
import type { MasterMeta } from '../types'

const AKAR_REPO = resolve(__dirname, '../../../../..')
const CONFIG_BACKEND = resolve(AKAR_REPO, 'backend/app/Config/MasterData.php')

/** Kunci entity tingkat atas `$definitions` (indentasi 8 spasi: `'agama' => [`). */
function entityBackend(): string[] {
  if (!existsSync(CONFIG_BACKEND)) {
    throw new Error(`U5: berkas sumber master backend tidak ditemukan di ${CONFIG_BACKEND}. Test pembanding peta grup tidak bisa dijalankan.`)
  }
  const php = readFileSync(CONFIG_BACKEND, 'utf-8')
  const keys = [...php.matchAll(/^ {8}'([a-z0-9-]+)' => \[/gm)].map((m) => m[1]!)
  if (keys.length === 0) throw new Error('U5: tidak ada entity yang terbaca dari Config/MasterData.php (format berubah?).')
  return keys
}

const dipetakan = MASTER_GRUP.flatMap((g) => g.entities)

function metaPalsu(key: string): MasterMeta {
  return { key, label: key } as MasterMeta
}

describe('Peta grup Master Data (CR-198 K2 / U5)', () => {
  it('berkas backend terbaca dan memuat master yang dikenal', () => {
    const keys = entityBackend()
    expect(keys).toEqual(expect.arrayContaining(['agama', 'jabatan', 'kelas-jabatan', 'faq-article']))
  })

  it('peta tidak menyebut entity yang tidak ada di backend', () => {
    const backend = new Set(entityBackend())
    expect([...dipetakan, ...MASTER_LAINNYA].filter((e) => !backend.has(e))).toEqual([])
  })

  it('setiap entity backend dipetakan ke satu grup, atau tercantum di MASTER_LAINNYA (keputusan sadar)', () => {
    const tanpaGrup = entityBackend().filter((e) => !dipetakan.includes(e))
    expect(tanpaGrup.sort()).toEqual([...MASTER_LAINNYA].sort())
  })

  it('tidak ada entity ganda di peta', () => {
    expect(new Set(dipetakan).size).toBe(dipetakan.length)
    expect(dipetakan.filter((e) => MASTER_LAINNYA.includes(e))).toEqual([])
  })

  it('kelompokkanMaster: urutan grup = peta lalu "Lainnya"; urutan master = urutan meta; entity asing masuk "Lainnya"; grup kosong disembunyikan', () => {
    const metas = ['agama', 'entitas-baru', 'jabatan', 'provinsi', 'unit', 'jenis-libur'].map(metaPalsu)
    const grup = kelompokkanMaster(metas)
    expect(grup.map((g) => [g.label, g.items.map((m) => m.key)])).toEqual([
      ['Jabatan, Unit & Satker', ['jabatan', 'unit']],
      ['Data Umum & Wilayah', ['agama', 'provinsi']],
      [GRUP_LAINNYA.label, ['entitas-baru', 'jenis-libur']],
    ])
  })
})
