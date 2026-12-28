import test from 'node:test';
import assert from 'node:assert/strict';
import { createListening } from '../src/utils/podcastListening.js';

function setup() {
  const sent = [];
  let id = 0;
  return { sent, listening: createListening((data) => sent.push(data), () => `s${++id}`) };
}
const play = (listening, from, to, duration = 100) => { for (let at = from; at <= to; at += 0.5) listening.tick(at, duration); };
const percent = (row) => row.heard.split('1').length - 1;

test('a play is reported after five seconds and then every twenty', () => {
  const { sent, listening } = setup();
  play(listening, 0, 4.5);
  listening.report();
  assert.equal(sent.length, 0);
  play(listening, 5, 25);
  assert.deepEqual(sent.map((row) => row.seconds), [5, 25]);
  assert.ok(sent.every((row) => row.session === 's1' && row.heard.length === 100));
});

test('skipped parts are not counted as heard', () => {
  const { sent, listening } = setup();
  play(listening, 0, 10);
  listening.seeked(90);
  play(listening, 90, 100);
  listening.finish();
  const last = sent.at(-1);
  assert.equal(last.seconds, 20);
  assert.equal(percent(last), 21);
});

test('playing again after the end is a new play', () => {
  const { sent, listening } = setup();
  play(listening, 0, 100);
  listening.finish();
  assert.equal(percent(sent.at(-1)), 100);
  play(listening, 0, 6);
  assert.equal(sent.at(-1).session, 's2');
});
