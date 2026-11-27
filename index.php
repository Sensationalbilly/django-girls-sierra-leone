<?php require_once __DIR__ . '/includes/config.php'; require_once __DIR__ . '/includes/events.php';
$page_title = 'Home';
try {
    $home_events = db()->query('SELECT ' . EVENT_COLUMNS . " FROM events e WHERE e.status = 'published' AND e.ends_at >= NOW() ORDER BY e.starts_at LIMIT 3")->fetchAll();
    $home_stats = db()->query("SELECT (SELECT COUNT(*) FROM users WHERE status = 'active') members, (SELECT COUNT(*) FROM users WHERE status = 'active' AND is_mentor = 1) mentors,
        (SELECT COUNT(*) FROM resources WHERE is_published = 1) resources, (SELECT COUNT(*) FROM events WHERE status = 'published') events")->fetch();
} catch (PDOException $ex) { $home_events = []; $home_stats = null; }
$home_mine = my_registrations(array_column($home_events, 'id'));
include __DIR__ . '/includes/header.php'; ?>
<?php $headline = 'Learn to build websites with Python and Django.'; ?>
<section class="hero">
  <div class="container hero-grid">
    <div class="hero-content">
      <p class="kicker hero-in" style="--d: 0ms">Django Girls Sierra Leone</p>
      <h1 aria-label="<?= e($headline) ?>"><?php foreach (explode(' ', $headline) as $i => $word): ?><span class="w" aria-hidden="true"><span style="--i: <?= $i ?>"><?= e($word) ?></span></span> <?php endforeach; ?></h1>
      <p class="lead hero-in" style="--d: 450ms">A free community for women in Sierra Leone. Follow the official Django Girls tutorial, join hands-on workshops, learn from shared resources and get one-to-one help from a mentor.</p>
      <div class="hero-actions hero-in" style="--d: 550ms">
        <?php if (signed_in()): ?>
          <a class="btn btn-primary" href="dashboard.php">Go to your dashboard</a>
        <?php else: ?>
          <a class="btn btn-primary" href="register.php">Create a free account</a>
          <a class="btn btn-secondary" href="#how-it-works">See how it works</a>
        <?php endif; ?>
      </div>
      <ul class="hero-trust checklist hero-in" style="--d: 650ms">
        <li>Free, no payment details</li>
        <li>Official Django Girls curriculum</li>
        <?php if ($home_stats): ?><li><?= (int)$home_stats['members'] ?> members, <?= (int)$home_stats['mentors'] ?> mentors</li><?php else: ?><li><?= count(chapters()) ?> chapters in <?= count(CURRICULUM) ?> stages</li><?php endif; ?>
      </ul>
    </div>

    <div class="hero-visual">
      <?php include __DIR__ . '/includes/hero_preview.php'; ?>
    </div>
  </div>
</section>

<?php if ($home_stats): ?>
<section class="stats-band" aria-label="The community in numbers">
  <div class="container stats-row">
    <?php foreach ([['members', 'Members learning'], ['mentors', 'Volunteer mentors'], ['resources', 'Learning resources'], ['events', 'Workshops and events']] as $i => [$key, $label]): ?>
      <div class="stat-cell" data-reveal>
        <strong data-count="<?= (int)$home_stats[$key] ?>"><?= (int)$home_stats[$key] ?></strong>
        <span><?= e($label) ?></span>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<div class="topic-strip" aria-hidden="true">
  <div class="topic-track">
    <?php for ($r = 0; $r < 2; $r++): foreach (['Command line', 'Python', 'HTML', 'CSS', 'Git and GitHub', 'Django models', 'Templates', 'Forms', 'Deployment', 'Django admin'] as $t): ?>
      <span><?= e($t) ?></span>
    <?php endforeach; endfor; ?>
  </div>
</div>

<section class="section section-muted" id="platform">
  <div class="container">
    <div class="section-head" data-reveal>
      <h2>Everything you need to start coding</h2>
      <p>One account gives you the tutorial tracker, events, a learning library, a friendly forum and mentors.</p>
    </div>
    <div class="feature-grid">
      <?php foreach ([
        ['book', 'Track the tutorial', 'Tick off all ' . count(chapters()) . ' chapters of the Django Girls tutorial and watch your progress, streaks and achievements grow.'],
        ['calendar', 'Workshops and events', 'Register for workshops, training and study circles in Freetown and online, then check in on the day.'],
        ['bookmark', 'Learning library', 'Tutorials, video lessons, guides and cheat sheets picked by coaches. Watch videos right on the site and track what you finish.'],
        ['chat', 'Community forum', 'Ask questions, share what you built and help others. Mentors and coaches answer too.'],
        ['users', 'Mentorship', 'Request a mentor who knows the topic you are learning and get one-to-one guidance.'],
        ['target', 'Made for you', 'Choose your interests and your dashboard recommends the events and resources that fit.'],
      ] as $i => [$ic, $title, $text]): ?>
        <div class="feature" data-reveal style="--reveal-delay: <?= $i * 60 ?>ms"><span class="st-icon"><?= icon($ic) ?></span><h3><?= e($title) ?></h3><p><?= e($text) ?></p></div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<?php if ($home_events): ?>
<section class="section" id="events">
  <div class="container">
    <div class="section-head row-head" data-reveal>
      <div><h2>Upcoming events</h2><p>Free workshops and sessions you can join. Places are limited, so register early.</p></div>
      <a class="btn btn-secondary" href="events.php">See all events</a>
    </div>
    <div class="card-grid" data-reveal>
      <?php foreach ($home_events as $i => $ev) echo event_card($ev, $home_mine[$ev['id']] ?? null, 'index.php#events', $i * 60); ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="section" id="how-it-works">
  <div class="container">
    <div class="section-head" data-reveal>
      <h2>How it works</h2>
      <p>Four steps from sign-up to your own blog running on the internet.</p>
    </div>

    <div class="walkthrough" data-walkthrough data-reveal>
      <ol class="wt-steps" role="tablist" aria-label="How it works">
        <li role="presentation">
          <button class="wt-step is-active" type="button" role="tab" id="wt-tab-1" aria-controls="wt-panel-1" aria-selected="true">
            <span class="wt-num">Step 1</span>
            <span class="wt-title">Create an account</span>
            <span class="wt-desc">Register with your name and email. Your password is stored as a secure hash, never in plain text.</span>
            <span class="wt-timer" aria-hidden="true"></span>
          </button>
        </li>
        <li role="presentation">
          <button class="wt-step" type="button" role="tab" id="wt-tab-2" aria-controls="wt-panel-2" aria-selected="false" tabindex="-1">
            <span class="wt-num">Step 2</span>
            <span class="wt-title">Follow the tutorial</span>
            <span class="wt-desc">Each chapter links straight to the official Django Girls tutorial, from the command line to Django forms.</span>
            <span class="wt-timer" aria-hidden="true"></span>
          </button>
        </li>
        <li role="presentation">
          <button class="wt-step" type="button" role="tab" id="wt-tab-3" aria-controls="wt-panel-3" aria-selected="false" tabindex="-1">
            <span class="wt-num">Step 3</span>
            <span class="wt-title">Track your progress</span>
            <span class="wt-desc">Tick off chapters on your dashboard. You always see your percentage and which chapter comes next.</span>
            <span class="wt-timer" aria-hidden="true"></span>
          </button>
        </li>
        <li role="presentation">
          <button class="wt-step" type="button" role="tab" id="wt-tab-4" aria-controls="wt-panel-4" aria-selected="false" tabindex="-1">
            <span class="wt-num">Step 4</span>
            <span class="wt-title">Put your blog online</span>
            <span class="wt-desc">Deploy to PythonAnywhere for free and share a real link to the website you built yourself.</span>
            <span class="wt-timer" aria-hidden="true"></span>
          </button>
        </li>
      </ol>

      <div class="wt-stage">
        <div class="wt-panel is-active" role="tabpanel" id="wt-panel-1" aria-labelledby="wt-tab-1">
          <div class="mock mock-form" aria-hidden="true">
            <div class="mock-title">Create your account</div>
            <div class="mock-label">Full name</div>
            <div class="mock-input"><span class="type type-1">Mariama Kamara</span></div>
            <div class="mock-label">Email address</div>
            <div class="mock-input"><span class="type type-2">mariama@example.com</span></div>
            <div class="mock-label">Password</div>
            <div class="mock-input"><span class="type type-3">&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;</span></div>
            <div class="mock-button">Create account</div>
            <div class="mock-success">Your account has been created.</div>
          </div>
          <ul class="wt-points">
            <li>Free, no payment details</li>
            <li>Takes under a minute</li>
            <li>Passwords hashed with bcrypt</li>
          </ul>
        </div>

        <div class="wt-panel" role="tabpanel" id="wt-panel-2" aria-labelledby="wt-tab-2" hidden>
          <div class="mock mock-browser" aria-hidden="true">
            <div class="mock-url">tutorial.djangogirls.org/en/django_models/</div>
            <div class="mock-body">
              <div class="mock-crumb">Chapter 9 of 20</div>
              <div class="mock-title">Django models</div>
              <pre class="mock-code"><span>from django.db import models</span><span> </span><span><b>class</b> Post(models.Model):</span><span>    title = models.CharField(max_length=200)</span><span>    text = models.TextField()</span><span>    published_date = models.DateTimeField()</span></pre>
            </div>
          </div>
          <ul class="wt-points">
            <li><?= count(chapters()) ?> chapters in <?= count(CURRICULUM) ?> stages</li>
            <li>Opens the official tutorial</li>
            <li>No setup needed to start</li>
          </ul>
        </div>

        <div class="wt-panel" role="tabpanel" id="wt-panel-3" aria-labelledby="wt-tab-3" hidden>
          <div class="mock mock-dash" aria-hidden="true">
            <div class="mock-dash-head"><span>Progress</span><strong class="mock-count">4 of 20</strong></div>
            <div class="mock-bar"><span></span></div>
            <ul class="mock-checks">
              <li><i></i>How the Internet works</li>
              <li><i></i>Introduction to the command line</li>
              <li><i></i>Python installation</li>
              <li><i></i>Code editor</li>
              <li class="is-next"><i></i>Introduction to Python <em>Up next</em></li>
            </ul>
          </div>
          <ul class="wt-points">
            <li>One click per chapter</li>
            <li>Progress saved to your account</li>
            <li>Recent sign-ins shown for safety</li>
          </ul>
        </div>

        <div class="wt-panel" role="tabpanel" id="wt-panel-4" aria-labelledby="wt-tab-4" hidden>
          <div class="mock mock-terminal" aria-hidden="true">
            <div class="term-line"><span class="term-prompt">$</span> git push origin main</div>
            <div class="term-line"><span class="term-prompt">$</span> pa_autoconfigure_django.py --python=3.10 https://github.com/mariama/my-first-blog.git</div>
            <div class="term-line term-dim">Running API sanity checks</div>
            <div class="term-line term-dim">Creating web app via API</div>
            <div class="term-line term-ok">All done. Your site is now live at https://mariama.pythonanywhere.com</div>
          </div>
          <div class="mock mock-site" aria-hidden="true">
            <div class="mock-url">mariama.pythonanywhere.com</div>
            <div class="mock-body">
              <div class="mock-site-title">Django Girls Blog</div>
              <div class="mock-post"><small>Published 12 Oct 2026</small><strong>My first post</strong></div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="section section-muted learn" id="curriculum">
  <div class="container learn-grid">
    <div class="learn-side">
      <div class="learn-sticky">
        <h2 data-reveal>What you will learn</h2>
        <p class="learn-intro" data-reveal>The full Django Girls curriculum in three stages, from your first terminal command to a blog running on the internet.</p>
        <ol class="stage-nav" data-reveal>
          <?php $n = 0; foreach (CURRICULUM as $section => $items): $n++; ?>
            <li>
              <a class="stage-link<?= $n === 1 ? ' is-active' : '' ?>" href="#stage-<?= $n ?>" data-stage-link="<?= $n ?>">
                <span class="stage-index">0<?= $n ?></span>
                <span class="stage-text"><strong><?= e($section) ?></strong><small><?= count($items) ?> chapters</small></span>
                <span class="stage-meter" aria-hidden="true"><span></span></span>
              </a>
            </li>
          <?php endforeach; ?>
        </ol>
        <div data-reveal>
          <?php if (signed_in()): ?>
            <a class="btn btn-primary" href="dashboard.php">Continue on your dashboard</a>
          <?php else: ?>
            <a class="btn btn-primary" href="register.php">Start with chapter 1</a>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="timeline" data-timeline>
      <div class="timeline-rail" aria-hidden="true"><span class="timeline-fill"></span></div>
      <?php $n = 0; foreach (CURRICULUM as $section => $items): $n++; ?>
        <div class="tl-stage" id="stage-<?= $n ?>" data-stage="<?= $n ?>">
          <div class="tl-stage-head" data-reveal>
            <span class="tl-stage-dot" aria-hidden="true"></span>
            <div><span class="tl-stage-label">Stage <?= $n ?></span><h3><?= e($section) ?></h3></div>
          </div>
          <ol class="tl-list">
            <?php foreach ($items as $slug => $title): ?>
              <li class="tl-item" data-reveal>
                <span class="tl-node" aria-hidden="true"></span>
                <a class="tl-card" href="<?= e(chapter_url($slug)) ?>" target="_blank" rel="noopener noreferrer">
                  <span class="tl-num">Chapter <?= chapters()[$slug]['number'] ?></span>
                  <span class="tl-title"><?= e($title) ?></span>
                  <span class="tl-summary"><?= e(CHAPTER_SUMMARIES[$slug]) ?></span>
                  <span class="tl-open" aria-hidden="true"></span>
                </a>
              </li>
            <?php endforeach; ?>
          </ol>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section faq" id="faq">
  <div class="container faq-grid">
    <div class="faq-intro" data-reveal>
      <h2>Questions, answered</h2>
      <p>What to know before you start. The <a class="link" href="https://tutorial.djangogirls.org/en/" target="_blank" rel="noopener noreferrer">official tutorial</a> is open to everyone, so you can also read a few chapters first.</p>
    </div>
    <div class="faq-list">
      <?php
      $faqs = [
          'Do I need any coding experience?' => 'No. The tutorial starts with how the internet works and how to open a terminal. Every step is explained, and you only need to be comfortable using a computer.',
          'Is it really free?' => 'Yes. Creating an account here is free, the Django Girls tutorial is free and open source, and the deployment chapter uses a free PythonAnywhere account.',
          'What do I need to get started?' => 'A computer running Windows, macOS or Linux and an internet connection. The tutorial walks you through installing Python, a code editor and Django.',
          'Can I learn at my own pace?' => 'Yes. There are no deadlines. Your progress is saved to your account, so you can stop after any chapter and pick up where you left off.',
          'How do mentors work?' => 'Experienced members can volunteer as mentors from their settings. You can send a mentor a short request; once they accept, you both see each other\'s email and agree how to meet.',
          'Do I have to attend events in person?' => 'No. Many sessions are online. In-person workshops take place in Freetown. On the day you check in with a short code so your attendance counts towards your progress.',
          'Is this an official Django Girls website?' => 'No. This is a student project built for a web programming course. It links to the official Django Girls tutorial but is not run by the Django Girls Foundation.',
          'What happens to my data?' => 'We store your name, email, a hashed password, your profile and interests, the chapters, events and resources you complete, and your recent sign-ins. Your profile is visible to other signed-in members only, and you can delete your account at any time from Settings.',
      ];
      $i = 0;
      foreach ($faqs as $q => $a): ?>
        <details class="faq-item" data-reveal<?= $i++ === 0 ? ' open' : '' ?>>
          <summary><?= e($q) ?><span class="faq-icon" aria-hidden="true"></span></summary>
          <div class="faq-answer"><p><?= e($a) ?></p></div>
        </details>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<?php if (!signed_in()): ?>
<section class="section">
  <div class="container cta" data-reveal>
    <div>
      <h2>Ready to start?</h2>
      <p>It takes less than a minute to set up your account.</p>
    </div>
    <a class="btn btn-primary" href="register.php">Create a free account</a>
  </div>
</section>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
