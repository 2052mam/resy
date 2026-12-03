<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <div class="brand-icon">🎓</div>
    <div class="brand-text">
      <b><?= htmlspecialchars($user['full_name'] ?? 'کاربر') ?></b>
      <span>داشبورد کارآموز</span>
    </div>
  </div>
  <nav class="sidebar-nav">
    <a href="dashboard.php?tab=stats" class="nav-item <?= ($tab??'')=='stats'?'active':'' ?>"><span class="nav-icon">📊</span> آمار و مالی</a>
    <a href="dashboard.php?tab=bookings" class="nav-item <?= ($tab??'')=='bookings'?'active':'' ?>"><span class="nav-icon">📅</span> رزروهای من</a>
    <a href="dashboard.php?tab=new_book" class="nav-item <?= ($tab??'')=='new_book'?'active':'' ?>"><span class="nav-icon">➕</span> رزرو جدید</a>
    <a href="dashboard.php?tab=files" class="nav-item <?= ($tab??'')=='files'?'active':'' ?>"><span class="nav-icon">📁</span> جزوات آموزشی</a>
    <a href="dashboard.php?tab=notes" class="nav-item <?= ($tab??'')=='notes'?'active':'' ?>"><span class="nav-icon">📝</span> یادداشت‌های آموزشی</a>
    <a href="courses.php" class="nav-item <?= ($tab??'')=='courses'?'active':'' ?>"><span class="nav-icon">🎬</span> ویدیوهای آموزشی</a>
    <a href="my_courses.php" class="nav-item <?= ($tab??'')=='my_courses'?'active':'' ?>"><span class="nav-icon">📚</span> دوره‌های من</a>
    <a href="exams.php" class="nav-item <?= ($tab??'')=='exams'?'active':'' ?>"><span class="nav-icon">📝</span> آزمون آنلاین</a>
    <a href="support.php" class="nav-item <?= ($tab??'')=='support'?'active':'' ?>"><span class="nav-icon">💬</span> پشتیبانی</a>
  </nav>
  <div class="sidebar-footer">
    <a href="logout.php" class="nav-item logout"><span class="nav-icon">🚪</span> خروج از حساب</a>
  </div>
</aside>
<script>
(function(){
  var baseSec = <?= (int)get_tehran_seconds_of_day() ?>;
  var syncMs  = Date.now();
  var closedWarningText = <?= json_encode(get_booking_closed_warning_text(), JSON_UNESCAPED_UNICODE) ?>;

  window.getTehranSecondsOfDay = function(){
    var elapsed = Math.max(0, Math.floor((Date.now() - syncMs) / 1000));
    return ((baseSec + elapsed) % 86400 + 86400) % 86400;
  };

  window.reSyncTehranClock = function(sec){
    if (typeof sec === 'number' && !isNaN(sec)) {
      baseSec = ((Math.floor(sec) % 86400) + 86400) % 86400;
      syncMs  = Date.now();
    }
  };

  function ensurePopupEngine(){
    if (typeof window.showAppPopup === 'function') return;
    var overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.innerHTML =
      '<div class="modal-box">' +
        '<div class="modal-icon">🔔</div>' +
        '<div class="modal-title"></div>' +
        '<div class="modal-text"></div>' +
        '<div class="modal-counter"></div>' +
        '<button type="button" class="btn btn-success modal-close-btn">متوجه شدم</button>' +
      '</div>';
    document.body.appendChild(overlay);

    var box       = overlay.querySelector('.modal-box');
    var titleEl   = overlay.querySelector('.modal-title');
    var textEl    = overlay.querySelector('.modal-text');
    var counterEl = overlay.querySelector('.modal-counter');
    var closeBtn  = overlay.querySelector('.modal-close-btn');
    var queue     = [];
    var showing   = false;
    var currentOnClose = null;

    function showNext(){
      if (queue.length === 0) { showing = false; overlay.classList.remove('show'); return; }
      showing = true;
      var item = queue.shift();
      currentOnClose = typeof item.onClose === 'function' ? item.onClose : null;
      box.className = 'modal-box ' + (item.type || '');
      titleEl.textContent = item.title || '';
      textEl.textContent = item.text || '';
      counterEl.textContent = queue.length > 0 ? ('(' + queue.length + ' اعلان دیگر در صف)') : '';
      overlay.classList.add('show');
    }

    function closeModal(){
      overlay.classList.remove('show');
      var cb = currentOnClose;
      currentOnClose = null;
      if (cb) { cb(); }
      setTimeout(showNext, 200);
    }

    closeBtn.addEventListener('click', closeModal);
    overlay.addEventListener('click', function(e){ if (e.target === overlay) closeModal(); });

    window.showAppPopup = function(item){
      queue.push(item);
      if (!showing) showNext();
    };
  }

  window.showBookingClosedPopup = function(onClose){
    ensurePopupEngine();
    window.showAppPopup({
      type: 'error',
      title: 'عدم امکان ثبت رزرو',
      text: closedWarningText,
      onClose: onClose
    });
  };

  document.addEventListener('DOMContentLoaded', function(){
    var newBookLinks = document.querySelectorAll('a[href="dashboard.php?tab=new_book"]');
    Array.prototype.forEach.call(newBookLinks, function(link){
      link.addEventListener('click', function(e){
        var hour = Math.floor(window.getTehranSecondsOfDay() / 3600);
        if (hour < 10 || hour >= 22) {
          e.preventDefault();
          var sb = document.getElementById('sidebar');
          var ov = document.getElementById('overlay');
          if (sb) sb.classList.remove('open');
          if (ov) ov.classList.remove('show');
          window.showBookingClosedPopup();
        }
      });
    });
  });
})();
</script>
