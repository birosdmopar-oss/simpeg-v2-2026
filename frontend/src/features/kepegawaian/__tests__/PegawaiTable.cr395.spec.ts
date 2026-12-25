/** CR-395 (U-31): dengan kolom SKP Periodik tabel Daftar Pegawai dipadatkan supaya Nilai Akhir tidak tertutup kolom Aksi. */
import { mount, RouterLinkStub } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import { DEFAULT_COLUMN_KEYS, SKP_COLUMN_KEYS } from '../columns'
import PegawaiTable from '../components/PegawaiTable.vue'

const kelas = (columnKeys: string[]) =>
  mount(PegawaiTable, { props: { rows: [], columnKeys, loading: false, canDelete: false }, global: { stubs: { RouterLink: RouterLinkStub } } })
    .get('[data-testid="pegawai-table"]')
    .classes()

describe('PegawaiTable — kepadatan (CR-395)', () => {
  it('padat saat kolom SKP Periodik tampil, biasa pada kolom bawaan', () => {
    expect(kelas([...DEFAULT_COLUMN_KEYS, ...SKP_COLUMN_KEYS])).toContain('tabel-padat')
    expect(kelas(DEFAULT_COLUMN_KEYS)).not.toContain('tabel-padat')
  })
})
