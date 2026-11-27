  </main>
  <footer class="site-footer">
    <div class="container">
      <div class="footer-grid">
        <div class="footer-brand">
          <a class="footer-logo" href="index.php" aria-label="Django Girls Sierra Leone home">
            <?= wordmark() ?>
            <span class="brand-tag">Sierra Leone</span>
          </a>
          <p>A free community for women learning to code in Sierra Leone. Follow the Django Girls tutorial, join workshops, share resources and find a mentor.</p>
          <a class="footer-org" href="https://djangogirls.org/" target="_blank" rel="noopener noreferrer"><?= icon('globe', 16) ?>djangogirls.org</a>
        </div>

        <nav class="footer-col" aria-label="Explore">
          <h2>Explore</h2>
          <ul>
            <li><a href="index.php">Home</a></li>
            <li><a href="events.php">Events and workshops</a></li>
            <li><a href="index.php#curriculum">What you will learn</a></li>
            <li><a href="index.php#faq">Questions</a></li>
          </ul>
        </nav>

        <nav class="footer-col" aria-label="Community">
          <h2>Community</h2>
          <ul>
            <?php if (signed_in()): ?>
              <li><a href="dashboard.php">Dashboard</a></li>
              <li><a href="resources.php">Resources</a></li>
              <li><a href="community.php">Forum</a></li>
              <li><a href="mentorship.php">Mentorship</a></li>
            <?php else: ?>
              <li><a href="register.php">Create an account</a></li>
              <li><a href="login.php">Sign in</a></li>
            <?php endif; ?>
          </ul>
        </nav>

        <nav class="footer-col" aria-label="Resources">
          <h2>Resources</h2>
          <ul>
            <li><a href="https://tutorial.djangogirls.org/en/" target="_blank" rel="noopener noreferrer">Django Girls tutorial<?= icon('external', 13) ?></a></li>
            <li><a href="https://tutorial-extensions.djangogirls.org/en/" target="_blank" rel="noopener noreferrer">Tutorial extensions<?= icon('external', 13) ?></a></li>
            <li><a href="https://docs.djangoproject.com/" target="_blank" rel="noopener noreferrer">Django documentation<?= icon('external', 13) ?></a></li>
            <li><a href="https://www.python.org/" target="_blank" rel="noopener noreferrer">Python.org<?= icon('external', 13) ?></a></li>
          </ul>
        </nav>
      </div>

      <div class="footer-bottom">
        <div>
          <p class="footer-copy">&copy; <?= date('Y') ?> Django Girls Sierra Leone community platform. DCOMP207 Web Programming project.</p>
          <p class="footer-note">Academic demonstration project. Not an official Django Girls service.</p>
        </div>
        <a class="footer-top" href="#main">Back to top<span class="footer-top-arrow" aria-hidden="true"></span></a>
      </div>
    </div>
  </footer>
  <div class="toast-region" aria-live="polite" data-toasts></div>
</body>
</html>
