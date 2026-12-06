import assert from 'node:assert/strict'
import { appointmentDoneChartColor } from '../src/utils/appointmentStatusColors.js'

assert.equal(appointmentDoneChartColor('انجام شد'), '#c8e6c9')
assert.equal(appointmentDoneChartColor('انجام نشد'), '#ffcdd2')
assert.equal(appointmentDoneChartColor('ترمیم'), '#e1bee7')
assert.equal(appointmentDoneChartColor('مشاوره'), '#eeeeee')
assert.equal(appointmentDoneChartColor(''), '#94a3b8')
assert.equal(appointmentDoneChartColor('نامشخص'), '#94a3b8')

console.log('appointment-done-chart-color: ok')
