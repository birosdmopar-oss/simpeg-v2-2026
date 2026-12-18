/**
 * CR-317: satu request per perubahan filter, debounce Cari, dan penanda respons basi (`useMuatDaftar`).
 */
import { flushPromises, mount } from '@vue/test-utils'
import { defineComponent, h, nextTick, ref } from 'vue'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { useMuatDaftar } from '../useMuatDaftar'

function pasang(opsiTambahan: { aktif?: () => boolean } = {}) {
  const page = ref(1)
  const status = ref('')
  const unit = ref('')
  const cari = ref('')
  const panggilan: { page: number; status: string; cari: string }[] = []
  let api!: ReturnType<typeof useMuatDaftar>
  const w = mount(
    defineComponent({
      setup() {
        api = useMuatDaftar({
          page,
          filter: [status, unit],
          cari,
          muat: () => panggilan.push({ page: page.value, status: status.value, cari: api.cariBerlaku.value }),
          ...opsiTambahan,
        })
        return () => h('div')
      },
    }),
  )
  return { page, status, unit, cari, panggilan, api: () => api, w }
}

beforeEach(() => vi.useFakeTimers())
afterEach(() => vi.useRealTimers())

describe('useMuatDaftar (CR-317)', () => {
  it('ganti filter di halaman 3 → halaman kembali 1 dan HANYA satu muat (dulu dua: watch page + watch filter)', async () => {
    const { page, status, panggilan } = pasang()
    page.value = 3
    await nextTick()
    expect(panggilan).toHaveLength(1)
    panggilan.length = 0

    status.value = '1'
    await nextTick()
    expect(page.value).toBe(1)
    expect(panggilan).toEqual([{ page: 1, status: '1', cari: '' }])
  })

  it('N perubahan filter → N request (satu per perubahan)', async () => {
    const { page, status, unit, panggilan } = pasang()
    for (const [i, v] of ['0', '1', '2', '3'].entries()) {
      page.value = 2 + i
      await nextTick()
      panggilan.length = 0
      status.value = v
      await nextTick()
      expect(panggilan).toHaveLength(1)
    }
    panggilan.length = 0
    unit.value = '5'
    status.value = ''
    await nextTick()
    expect(panggilan).toHaveLength(1)
  })

  it('mengetik 10 huruf di Cari → satu request sesudah jeda 300 ms, dengan kata kunci ter-trim', async () => {
    const { cari, panggilan, page } = pasang()
    page.value = 4
    await nextTick()
    panggilan.length = 0
    for (const huruf of 'budi santo'.split('')) {
      cari.value += huruf
      await nextTick()
      vi.advanceTimersByTime(100)
    }
    expect(panggilan).toHaveLength(0)
    vi.advanceTimersByTime(300)
    await nextTick()
    expect(panggilan).toEqual([{ page: 1, status: '', cari: 'budi santo' }])
  })

  it('setelCari: kotak & nilai berlaku diset bersamaan tanpa muat susulan sesudah jeda', async () => {
    const { cari, panggilan, status, api } = pasang()
    cari.value = 'abc'
    vi.advanceTimersByTime(300)
    await nextTick()
    panggilan.length = 0

    status.value = '2'
    api().setelCari('')
    await nextTick()
    expect(cari.value).toBe('')
    expect(panggilan).toEqual([{ page: 1, status: '2', cari: '' }])
    vi.advanceTimersByTime(1000)
    await nextTick()
    expect(panggilan).toHaveLength(1)
  })

  it('aktif() = false → perubahan tidak memuat', async () => {
    let aktif = false
    const { status, panggilan } = pasang({ aktif: () => aktif })
    status.value = '1'
    await nextTick()
    expect(panggilan).toHaveLength(0)
    aktif = true
    status.value = '2'
    await nextTick()
    expect(panggilan).toHaveLength(1)
  })

  it('penanda respons basi: hanya token terakhir yang terkini; dilepas → semua basi', async () => {
    const { api, w } = pasang()
    const a = api().mulai()
    const b = api().mulai()
    expect(api().terkini(a)).toBe(false)
    expect(api().terkini(b)).toBe(true)
    api().batalkan()
    expect(api().terkini(b)).toBe(false)
    const c = api().mulai()
    w.unmount()
    await flushPromises()
    expect(api().terkini(c)).toBe(false)
  })
})
