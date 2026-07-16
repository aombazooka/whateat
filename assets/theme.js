/* WhatEat · ตัวสลับธีมมืด/สว่าง (โหลดใน <head> แบบ sync เพื่อกันจอกระพริบ)
   - จำค่าที่ผู้ใช้เลือกไว้ใน localStorage; ถ้ายังไม่เคยเลือก = ตามการตั้งค่าของระบบ (OS)
   - ปุ่มสลับ = อีลิเมนต์ใดก็ได้ที่มี attribute [data-theme-toggle] */
(function () {
  var KEY = 'whateat_theme';
  var root = document.documentElement;
  var mq;
  try { mq = window.matchMedia('(prefers-color-scheme: light)'); } catch (e) {}

  var saved = null;
  try { saved = localStorage.getItem(KEY); } catch (e) {}
  root.setAttribute('data-theme', saved || ((mq && mq.matches) ? 'light' : 'dark'));

  function relabel() {
    var isLight = root.getAttribute('data-theme') === 'light';
    var els = document.querySelectorAll('[data-theme-toggle]');
    for (var i = 0; i < els.length; i++) {
      els[i].textContent = isLight ? '🌙' : '☀️';
      els[i].setAttribute('aria-label', isLight ? 'สลับเป็นธีมมืด' : 'สลับเป็นธีมสว่าง');
      els[i].setAttribute('title', isLight ? 'ธีมมืด' : 'ธีมสว่าง');
    }
  }

  function toggle() {
    var next = root.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
    root.setAttribute('data-theme', next);
    try { localStorage.setItem(KEY, next); } catch (e) {}
    relabel();
  }

  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-theme-toggle]') : null;
    if (b) { e.preventDefault(); toggle(); }
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', relabel);
  } else {
    relabel();
  }
})();
