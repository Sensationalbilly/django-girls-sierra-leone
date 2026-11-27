<?php
// Hero visual used on the home page and the sign-in / register side panel:
// the learner photo, a terminal line confirming a migration, and the progress card.
// Decorative only, so it is hidden from screen readers.
?>
<div class="pv" aria-hidden="true">
  <div class="pv-photo">
    <img src="assets/img/hero-learner.png" width="500" height="500" alt="">
  </div>

  <div class="pv-term">
    <div><span class="pv-prompt">$</span> python manage.py migrate</div>
    <div class="pv-ok"><span class="pv-tick"></span>Applying blog.0001_initial... OK</div>
  </div>

  <div class="pv-card">
    <div class="hc-head"><span>Your progress</span><strong data-count="45" data-suffix="%" data-delay="1400">45%</strong></div>
    <div class="hc-bar"><span></span></div>
    <ul class="hc-list">
      <li class="is-done"><i></i>Django models<small>Chapter 9</small></li>
      <li class="is-next"><i></i>Django admin<small>Up next</small></li>
    </ul>
  </div>
</div>
