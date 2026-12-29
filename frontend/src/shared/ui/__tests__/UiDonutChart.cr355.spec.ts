/** CR-355 (T-15): legenda donat bisa menampilkan jumlah dan persen; bawaan tetap hanya label. */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import UiDonutChart from '../UiDonutChart.vue'

const slices = [
  { label: 'PNS', value: 1826, color: '#111' },
  { label: 'PPPK', value: 174, color: '#222' },
]

describe('UiDonutChart — legenda bernilai', () => {
  it('nilai: jumlah berpemisah ribuan + persen', () => {
    const teks = mount(UiDonutChart, { props: { slices, nilai: true } }).findAll('li').map((l) => l.findAll(':scope > span').slice(1).map((s) => s.text().replace(/\s+/g, ' ')).join(' '))
    expect(teks).toEqual(['PNS 1.826 (91,3%)', 'PPPK 174 (8,7%)'])
  })

  it('bawaan: hanya label', () => {
    expect(mount(UiDonutChart, { props: { slices } }).findAll('li').map((l) => l.text())).toEqual(['PNS', 'PPPK'])
  })
})
