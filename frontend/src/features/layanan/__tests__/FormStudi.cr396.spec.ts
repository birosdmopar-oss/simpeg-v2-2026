/** CR-396: opsi pegawai yang datang terlambat dibuang (O-75) dan data SK wajib berbintang (U-60) di form Tugas/Izin Belajar. */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'

import { Role } from '@/features/auth/types'
import { loginAs } from '@/shared/layouts/__tests__/shellTestUtils'
import { UiSelect, UiTextField } from '@/shared/ui'

import PegawaiPicker from '../components/PegawaiPicker.vue'
import StudiFormDialog from '../components/StudiFormDialog.vue'
import type { StudiOpsi, StudiService } from '../services/studi.service'
import { STUDI_CONFIG } from '../studiConfig'

const A = '198001012005011001'
const B = '199001012015011002'
const opsi = (nip: string) =>
  ({ adalah_pic: false, can_create: true, berkas_wajib: false, slot_berkas: [], jenjang_pendidikan: [{ id_jenjang_pendidikan: 4, jenjang_pendidikan: `Jenjang ${nip}` }], up: `UP ${nip}`, pegawai: { nip } }) as unknown as StudiOpsi

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

function pasang(jenis: 'tb' | 'ib', ambil: (nip?: string) => Promise<StudiOpsi>) {
  loginAs(Role.SUPER_ADMIN as never)
  return mount(StudiFormDialog, { props: { open: true, row: null, cfg: STUDI_CONFIG[jenis], service: { opsi: ambil } as unknown as StudiService }, attachTo: document.body })
}
const up = (w: ReturnType<typeof pasang>) => w.findAllComponents(UiTextField).map((c) => c.props('modelValue')).filter((v) => String(v).startsWith('UP '))

describe.each(['tb', 'ib'] as const)('form %s', (jenis) => {
  it('jawaban pegawai A yang datang sesudah pegawai B diabaikan', async () => {
    const lepas: Record<string, (o: StudiOpsi) => void> = {}
    const w = pasang(jenis, (nip) => new Promise((r) => (lepas[nip!] = r)))
    await flushPromises()
    w.findComponent(PegawaiPicker).vm.$emit('pilih', A)
    await flushPromises()
    w.findComponent(PegawaiPicker).vm.$emit('pilih', B)
    await flushPromises()
    lepas[B]!(opsi(B))
    await flushPromises()
    lepas[A]!(opsi(A))
    await flushPromises()
    expect(up(w)).toEqual([`UP ${B}`])
    expect(JSON.stringify(w.findAllComponents(UiSelect).map((s) => s.props('options')))).not.toContain(`Jenjang ${A}`)
  })

  it('pegawai dikosongkan selagi memuat: opsinya tidak muncul lagi', async () => {
    let lepas!: (o: StudiOpsi) => void
    const w = pasang(jenis, () => new Promise((r) => (lepas = r)))
    await flushPromises()
    w.findComponent(PegawaiPicker).vm.$emit('pilih', A)
    await flushPromises()
    w.findComponent(PegawaiPicker).vm.$emit('pilih', '')
    await flushPromises()
    lepas(opsi(A))
    await flushPromises()
    expect(up(w)).toEqual([])
  })
})

it('Tugas Belajar "Langsung disetujui": No. SK, Tanggal SK, Dasar SK, No. Dasar berbintang; dua isian lain tidak', async () => {
  const w = pasang('tb', async () => opsi(A))
  await flushPromises()
  w.findComponent(PegawaiPicker).vm.$emit('pilih', A)
  await flushPromises()
  w.findAllComponents(UiSelect).find((s) => s.props('label') === 'Status Awal')!.vm.$emit('update:modelValue', '1')
  await flushPromises()
  const wajib = Object.fromEntries(w.findAllComponents(UiTextField).map((c) => [c.props('label'), Boolean(c.props('required'))]))
  expect(wajib).toMatchObject({ 'No. SK': true, 'Tanggal SK': true, 'Dasar SK': true, 'No. Dasar': true, 'Tanggal Dasar': false, 'Perihal Dasar': false })
})
