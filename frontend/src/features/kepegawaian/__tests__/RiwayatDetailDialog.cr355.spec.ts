/** CR-355 (T-14): dialog Detail menampilkan NAMA jenjang pendidikan dan sub rumpun jabatan, bukan ID atau "—". */
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'

import jabatan from '../riwayat/jenis/jabatan'
import pendidikan from '../riwayat/jenis/pendidikan'
import RiwayatDetailDialog from '../riwayat/RiwayatDetailDialog.vue'
import type { RiwayatRow } from '../types'

afterEach(() => {
  document.body.innerHTML = ''
})

async function teks(config: typeof jabatan, row: Record<string, unknown>): Promise<string> {
  const w = mount(RiwayatDetailDialog, { props: { open: true, config, row: row as RiwayatRow, adaLampiran: false }, attachTo: document.body })
  await flushPromises()
  const isi = document.body.textContent ?? ''
  w.unmount()
  return isi
}

describe('RiwayatDetailDialog — nama rujukan', () => {
  it('Jenjang Pendidikan memakai jenjang_pendidikan_singkat', async () => {
    expect(await teks(pendidikan, { id_jenjang_pendidikan: 77, jenjang_pendidikan_singkat: 'S-1' })).toMatch(/Jenjang Pendidikan\s*S-1/)
  })

  it('Sub Rumpun Jabatan dibaca dari teks tersimpan berpemisah ***', async () => {
    const f = jabatan.fields.find((x) => x.name === 'id_subrumpun_jabatan')
    expect(f).toBeDefined()
    expect(await teks({ ...jabatan, fields: [{ ...f!, showWhen: undefined }] }, { subrumpun_jabatan: 'Analis***Auditor' })).toContain('Analis, Auditor')
  })
})
