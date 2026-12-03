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
