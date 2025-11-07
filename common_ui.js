// 篩掉停用功能
function toggleActiveFilter() {
  if (typeof filterActiveOnly === 'undefined') {
    window.filterActiveOnly = false;
  }
  filterActiveOnly = !filterActiveOnly;
  const rows = document.querySelectorAll('tbody tr');
  rows.forEach(row => {
    const isActive = row.dataset.active === "1";
    row.style.display = (filterActiveOnly && !isActive) ? "none" : "";
  });
}

// 自動淡出提示訊息
window.addEventListener('DOMContentLoaded', () => {
  const flash = document.getElementById('flash-msg');
  if (flash) {
    setTimeout(() => {
      flash.style.transition = 'opacity 0.8s';
      flash.style.opacity = '0';
      setTimeout(() => flash.remove(), 800);
    }, 1000); // 1秒後開始淡出
  }
});

// 欄位重複資料檢查功能（多欄位通用）
window.duplicateFlags = window.duplicateFlags || {};

function checkDuplicateAuto(input) {
  const field = input.dataset.check;
  const value = input.value.trim();
  const table = input.form.dataset.table || 'dn_receiveno';
  const excludeId = input.form.querySelector('[name="id"]')?.value || '';

  const showId = input.id + '-check';
  const el = document.getElementById(showId);
  if (!el || !field || !value) {
    if (el) el.textContent = '';
    window.duplicateFlags[field] = false;
    return;
  }

  const params = new URLSearchParams({
    field,
    value,
    table,
  });
  if (excludeId) params.append("exclude_id", excludeId);

  fetch("check_duplicate.php", {
    method: "POST",
    headers: { "Content-Type": "application/x-www-form-urlencoded" },
    body: params.toString()
  })
  .then(resp => resp.json())
  .then(res => {
    el.style.fontSize = '0.8em';
    if (res.duplicate) {
      el.textContent = '（❌已重複）';
      el.style.color = 'red';
      el.title = '此欄位內容已存在，請更換';
      window.duplicateFlags[field] = true;
    } else {
      el.textContent = '（✅可使用）';
      el.style.color = 'green';
      el.title = '此欄位目前沒有重複';
      window.duplicateFlags[field] = false;
    }
  })
  .catch(() => {
    el.textContent = '⚠️ 檢查錯誤';
    el.style.color = 'gray';
    el.title = '伺服器錯誤';
    window.duplicateFlags[field] = false;
  });
}

// 自動綁定欄位檢查與防止送出
document.addEventListener('DOMContentLoaded', () => {
  // 綁定每個有 data-check 的欄位
  document.querySelectorAll('[data-check]').forEach(input => {
    input.addEventListener('blur', () => checkDuplicateAuto(input));
    input.addEventListener('input', () => checkDuplicateAuto(input));
  });

  // 防止重複資料送出
  document.querySelectorAll('form').forEach(form => {
    form.addEventListener('submit', e => {
      const submitter = e.submitter || document.activeElement;
      if (submitter?.classList?.contains('need-duplicate-check')) {
        const hasDuplicate = Object.values(window.duplicateFlags).some(Boolean);
        if (hasDuplicate) {
          alert('欄位資料已重複，請更換！');
          e.preventDefault();
        }
      }
    });
  });
});

function addToInput(fieldId, value) {
  if (!value) return;
  const input = document.getElementById(fieldId);
  const current = input.value.trim();
  const list = current ? current.split(',').map(v => v.trim()) : [];

  // 取得該 select 所有的選項值，依順序儲存
  const select = input.nextElementSibling;
  const options = Array.from(select.options)
    .map(opt => opt.value)
    .filter(v => v);

  // 處理範圍值 例如 1:1A
  if (value.includes(':')) {
    const [start, end] = value.split(':').map(v => v.trim());
    const startIndex = options.indexOf(start);
    const endIndex = options.indexOf(end);

    if (startIndex !== -1 && endIndex !== -1) {
      const [from, to] = startIndex <= endIndex ? [startIndex, endIndex] : [endIndex, startIndex];
      const rangeValues = options.slice(from, to + 1);
      rangeValues.forEach(v => {
        if (!list.includes(v)) {
          list.push(v);
        }
      });
    }
  } else {
    if (!list.includes(value)) {
      list.push(value);
    }
  }
  input.value = list.join(',');
}
