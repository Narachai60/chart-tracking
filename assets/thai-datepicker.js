/**
 * Thai Buddhist Era (พ.ศ.) Date Picker
 * Automatically enhances all <input type="date"> elements into Thai BE date pickers
 * while preserving ISO (YYYY-MM-DD, CE) values for forms, PHP/MySQL, and JS logic.
 */
(function (window, document) {
  'use strict';

  const MONTHS_TH = [
    'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน',
    'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'
  ];

  const WEEKDAYS_TH = ['อา', 'จ', 'อ', 'พ', 'พฤ', 'ศ', 'ส'];

  const nativeValueDesc = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');

  function pad2(n) {
    return String(n).padStart(2, '0');
  }

  function parseISO(str) {
    if (!str || typeof str !== 'string') return null;
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(str.trim());
    if (!m) return null;
    const y = parseInt(m[1], 10);
    const mo = parseInt(m[2], 10) - 1;
    const d = parseInt(m[3], 10);
    const dt = new Date(y, mo, d);
    if (dt.getFullYear() !== y || dt.getMonth() !== mo || dt.getDate() !== d) return null;
    return { year: y, month: mo, day: d };
  }

  function toISO(year, month, day) {
    return `${year}-${pad2(month + 1)}-${pad2(day)}`;
  }

  function formatBE(isoStr) {
    const p = parseISO(isoStr);
    if (!p) return '';
    return `${pad2(p.day)}/${pad2(p.month + 1)}/${p.year + 543}`;
  }

  function getToday() {
    const now = new Date();
    return { year: now.getFullYear(), month: now.getMonth(), day: now.getDate() };
  }

  /* ── Shared Popup Singleton ── */
  let popup = null;
  let activeInstance = null;
  let viewYear = new Date().getFullYear();
  let viewMonth = new Date().getMonth();

  let elTitle, elMonthSel, elYearInput, elDaysGrid;

  function ensurePopup() {
    if (popup) return popup;

    popup = document.createElement('div');
    popup.className = 'tdp-popup';
    popup.setAttribute('role', 'dialog');
    popup.setAttribute('aria-label', 'เลือกวันที่ (พ.ศ.)');

    const monthOptions = MONTHS_TH.map((name, idx) => `<option value="${idx}">${name}</option>`).join('');
    const weekdayCells = WEEKDAYS_TH.map(d => `<div class="tdp-weekday">${d}</div>`).join('');

    popup.innerHTML = `
      <div class="tdp-header">
        <button type="button" class="tdp-nav-btn tdp-prev" aria-label="เดือนก่อนหน้า">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"></polyline></svg>
        </button>
        <div class="tdp-title"></div>
        <button type="button" class="tdp-nav-btn tdp-next" aria-label="เดือนถัดไป">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>
        </button>
      </div>
      <div class="tdp-controls">
        <div class="tdp-ctrl-group">
          <label class="tdp-ctrl-label">เดือน</label>
          <select class="tdp-select">${monthOptions}</select>
        </div>
        <div class="tdp-ctrl-group">
          <label class="tdp-ctrl-label">ปี พ.ศ.</label>
          <input type="number" class="tdp-year-input" min="2400" max="2700" inputmode="numeric">
        </div>
      </div>
      <div class="tdp-weekdays">${weekdayCells}</div>
      <div class="tdp-days"></div>
      <div class="tdp-footer">
        <button type="button" class="tdp-today-btn">
          <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6">
            <rect x="2" y="2" width="12" height="12" rx="2.2"></rect>
            <rect x="5.5" y="5.5" width="5" height="5" rx="0.8" fill="currentColor" stroke="none"></rect>
          </svg>
          วันนี้
        </button>
        <button type="button" class="tdp-close-btn">ปิด</button>
      </div>
    `;

    document.body.appendChild(popup);

    elTitle     = popup.querySelector('.tdp-title');
    elMonthSel  = popup.querySelector('.tdp-select');
    elYearInput = popup.querySelector('.tdp-year-input');
    elDaysGrid  = popup.querySelector('.tdp-days');

    // Prevent clicks inside popup from closing it
    popup.addEventListener('mousedown', function (e) {
      if (e.target.tagName !== 'SELECT' && e.target.tagName !== 'INPUT') {
        e.preventDefault();
      }
    });

    popup.querySelector('.tdp-prev').addEventListener('click', function () {
      viewMonth -= 1;
      if (viewMonth < 0) {
        viewMonth = 11;
        viewYear -= 1;
      }
      renderCalendar();
    });

    popup.querySelector('.tdp-next').addEventListener('click', function () {
      viewMonth += 1;
      if (viewMonth > 11) {
        viewMonth = 0;
        viewYear += 1;
      }
      renderCalendar();
    });

    elMonthSel.addEventListener('change', function () {
      viewMonth = parseInt(this.value, 10);
      renderCalendar();
    });

    elYearInput.addEventListener('input', function () {
      const val = parseInt(this.value, 10);
      if (!isNaN(val) && val >= 2400 && val <= 2700) {
        viewYear = val - 543;
        renderCalendar(true);
      }
    });

    elYearInput.addEventListener('blur', function () {
      const val = parseInt(this.value, 10);
      if (isNaN(val) || val < 2400 || val > 2700) {
        this.value = viewYear + 543;
      }
    });

    elYearInput.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        this.blur();
      }
    });

    popup.querySelector('.tdp-today-btn').addEventListener('click', function () {
      if (!activeInstance) return;
      const t = getToday();
      selectDate(t.year, t.month, t.day);
    });

    popup.querySelector('.tdp-close-btn').addEventListener('click', closePopup);

    // Outside click & Escape
    document.addEventListener('mousedown', function (e) {
      if (!popup || !popup.classList.contains('tdp-open')) return;
      if (popup.contains(e.target)) return;
      if (activeInstance && activeInstance.wrap.contains(e.target)) return;
      closePopup();
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && popup && popup.classList.contains('tdp-open')) {
        closePopup();
      }
    });

    window.addEventListener('resize', positionPopup);
    window.addEventListener('scroll', positionPopup, true);

    return popup;
  }

  function renderCalendar(skipYearInput) {
    const beYear = viewYear + 543;
    elTitle.textContent = `${MONTHS_TH[viewMonth]} พ.ศ. ${beYear}`;
    elMonthSel.value = String(viewMonth);
    if (!skipYearInput) {
      elYearInput.value = String(beYear);
    }

    const selected = activeInstance ? parseISO(activeInstance.orig.value) : null;
    const today = getToday();

    const firstDayOfWeek = new Date(viewYear, viewMonth, 1).getDay(); // 0=Sun..6=Sat
    const daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();
    const prevMonthLastDate = new Date(viewYear, viewMonth, 0).getDate();

    const prevYear = viewMonth === 0 ? viewYear - 1 : viewYear;
    const prevMonth = viewMonth === 0 ? 11 : viewMonth - 1;
    const nextYear = viewMonth === 11 ? viewYear + 1 : viewYear;
    const nextMonth = viewMonth === 11 ? 0 : viewMonth + 1;

    const frag = document.createDocumentFragment();
    const totalCells = 42; // 6 rows x 7 cols

    for (let i = 0; i < totalCells; i++) {
      let cellYear, cellMonth, cellDay, isOther = false;

      if (i < firstDayOfWeek) {
        cellDay = prevMonthLastDate - firstDayOfWeek + 1 + i;
        cellMonth = prevMonth;
        cellYear = prevYear;
        isOther = true;
      } else if (i < firstDayOfWeek + daysInMonth) {
        cellDay = i - firstDayOfWeek + 1;
        cellMonth = viewMonth;
        cellYear = viewYear;
      } else {
        cellDay = i - (firstDayOfWeek + daysInMonth) + 1;
        cellMonth = nextMonth;
        cellYear = nextYear;
        isOther = true;
      }

      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'tdp-day';
      btn.textContent = String(cellDay);

      if (isOther) btn.classList.add('tdp-other-month');

      if (cellYear === today.year && cellMonth === today.month && cellDay === today.day) {
        btn.classList.add('tdp-today');
      }

      if (selected && cellYear === selected.year && cellMonth === selected.month && cellDay === selected.day) {
        btn.classList.add('tdp-selected');
      }

      btn.addEventListener('click', function () {
        selectDate(cellYear, cellMonth, cellDay);
      });

      frag.appendChild(btn);
    }

    elDaysGrid.innerHTML = '';
    elDaysGrid.appendChild(frag);
  }

  function selectDate(year, month, day) {
    if (!activeInstance) return;
    const iso = toISO(year, month, day);
    const orig = activeInstance.orig;
    orig.value = iso;
    orig.dispatchEvent(new Event('input', { bubbles: true }));
    orig.dispatchEvent(new Event('change', { bubbles: true }));
    closePopup();
  }

  function positionPopup() {
    if (!popup || !popup.classList.contains('tdp-open') || !activeInstance) return;

    const rect = activeInstance.display.getBoundingClientRect();
    const popupRect = popup.getBoundingClientRect();
    const vw = window.innerWidth;
    const vh = window.innerHeight;
    const gap = 6;

    let top = rect.bottom + gap;
    if (top + popupRect.height > vh - 8 && rect.top - popupRect.height - gap >= 8) {
      top = rect.top - popupRect.height - gap;
    }
    if (top < 8) top = 8;

    let left = rect.left;
    if (left + popupRect.width > vw - 8) {
      left = vw - popupRect.width - 8;
    }
    if (left < 8) left = 8;

    popup.style.top = `${Math.round(top)}px`;
    popup.style.left = `${Math.round(left)}px`;
  }

  function openPopup(instance) {
    if (instance.isReadOnly) return;
    ensurePopup();
    activeInstance = instance;

    const current = parseISO(instance.orig.value) || getToday();
    viewYear = current.year;
    viewMonth = current.month;

    renderCalendar();
    popup.classList.add('tdp-open');
    positionPopup();
  }

  function closePopup() {
    if (!popup) return;
    popup.classList.remove('tdp-open');
    activeInstance = null;
  }

  /* ── Upgrade a single <input type="date"> ── */
  function attach(orig) {
    if (!orig || orig.dataset.tdpInit === '1') return;
    orig.dataset.tdpInit = '1';

    const isReadOnly = orig.readOnly || orig.disabled;
    const isRequired = orig.required;
    const initialVal = orig.value || '';

    // Create wrapper
    const wrap = document.createElement('div');
    wrap.className = 'tdp-wrap';
    if (orig.classList.contains('fld')) {
      wrap.classList.add('tdp-inline');
    }

    // Create visible display input
    const display = document.createElement('input');
    display.type = 'text';
    display.readOnly = true;
    display.autocomplete = 'off';
    display.placeholder = isReadOnly ? '-' : 'วว/ดด/ปปปป (พ.ศ.)';
    display.className = (orig.className ? orig.className + ' ' : '') + 'tdp-display';
    if (isReadOnly) {
      display.classList.add('tdp-readonly-field');
    }
    if (orig.getAttribute('style')) {
      display.setAttribute('style', orig.getAttribute('style'));
    }

    // Clear button (for editable, non-required inputs)
    const clearBtn = document.createElement('button');
    clearBtn.type = 'button';
    clearBtn.className = 'tdp-clear';
    clearBtn.title = 'ล้างวันที่';
    clearBtn.setAttribute('aria-label', 'ล้างวันที่');
    clearBtn.innerHTML = '&times;';

    // Calendar icon
    const icon = document.createElement('span');
    icon.className = 'tdp-icon';
    icon.innerHTML = `
      <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
        <line x1="16" y1="2" x2="16" y2="6"></line>
        <line x1="8" y1="2" x2="8" y2="6"></line>
        <line x1="3" y1="10" x2="21" y2="10"></line>
      </svg>
    `;

    // Convert original input to hidden while keeping id, name, value, listeners
    orig.type = 'hidden';
    orig.parentNode.insertBefore(wrap, orig);
    wrap.appendChild(orig);
    wrap.appendChild(display);
    if (!isReadOnly && !isRequired) {
      wrap.appendChild(clearBtn);
    }
    wrap.appendChild(icon);

    function syncDisplay() {
      const val = nativeValueDesc.get.call(orig);
      display.value = formatBE(val);
      const canClear = !isReadOnly && !isRequired && Boolean(val);
      wrap.classList.toggle('tdp-can-clear', canClear);
      display.classList.toggle('tdp-has-clear', canClear);
    }

    // Intercept programmatic .value updates (e.g. deadline auto-calc, presets, reset)
    Object.defineProperty(orig, 'value', {
      configurable: true,
      get: function () {
        return nativeValueDesc.get.call(this);
      },
      set: function (v) {
        nativeValueDesc.set.call(this, v == null ? '' : String(v));
        syncDisplay();
      }
    });

    // Ensure initial value is synced
    nativeValueDesc.set.call(orig, initialVal);
    syncDisplay();

    const instance = { orig, wrap, display, isReadOnly, syncDisplay };

    if (!isReadOnly) {
      display.addEventListener('click', function () {
        if (activeInstance === instance && popup && popup.classList.contains('tdp-open')) {
          closePopup();
        } else {
          openPopup(instance);
        }
      });

      display.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          openPopup(instance);
        }
      });

      clearBtn.addEventListener('click', function (e) {
        e.stopPropagation();
        orig.value = '';
        orig.dispatchEvent(new Event('input', { bubbles: true }));
        orig.dispatchEvent(new Event('change', { bubbles: true }));
        if (activeInstance === instance) closePopup();
      });
    }

    // Handle parent form reset
    if (orig.form) {
      orig.form.addEventListener('reset', function () {
        setTimeout(syncDisplay, 0);
      });
    }
  }

  function init(root) {
    const scope = root || document;
    scope.querySelectorAll('input[type="date"]').forEach(attach);
  }

  window.ThaiDatePicker = {
    init: init,
    attach: attach,
    formatBE: formatBE,
    close: closePopup
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { init(document); });
  } else {
    init(document);
  }
})(window, document);
