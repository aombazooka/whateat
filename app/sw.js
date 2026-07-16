/* WhatEat Service Worker — network-first + cache fallback (offline shell) */
const CACHE = 'whateat-v1';
const SHELL = ['./', 'index.php', 'history.php', 'manifest.webmanifest', 'icons/icon.svg'];

self.addEventListener('install', e => {
  e.waitUntil(caches.open(CACHE).then(c => c.addAll(SHELL)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', e => {
  e.waitUntil(
    caches.keys().then(ks => Promise.all(ks.filter(k => k !== CACHE).map(k => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', e => {
  const url = new URL(e.request.url);
  // อย่าแคชสิ่งที่ต้องสด/มี session: API, login/logout/register
  if (e.request.method !== 'GET'
      || url.pathname.includes('actions.php')
      || /\/(login|logout|register)\.php/.test(url.pathname)) {
    return; // ให้ผ่านไปที่เครือข่ายตามปกติ
  }
  // network-first: ลองของสดก่อน เก็บลงแคช, ออฟไลน์ค่อยใช้แคช
  e.respondWith(
    fetch(e.request).then(res => {
      const copy = res.clone();
      caches.open(CACHE).then(c => c.put(e.request, copy)).catch(() => {});
      return res;
    }).catch(() => caches.match(e.request).then(m => m || caches.match('index.php')))
  );
});
