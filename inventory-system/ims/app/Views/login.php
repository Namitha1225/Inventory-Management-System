<?php $pageTitle = 'Sign in'; ?>
<section class="login-layout">
  <div class="login-brand-panel">
    <a class="brand light-brand" href="<?= e($basePath) ?>/"><span class="brand-mark">S</span><span>Stockroom<small>INVENTORY OPERATIONS</small></span></a>
    <div class="login-message"><span class="eyebrow">KNOW YOUR STOCK. MOVE WITH CONFIDENCE.</span><h1>Your inventory,<br>in perfect order.</h1><p>One place to manage stock, locations, orders and the details that keep your business moving.</p></div>
    <div class="login-panel-foot">Stockroom Inventory Management <span>·</span> Secure workspace</div>
  </div>
  <div class="login-form-panel">
    <div class="login-card">
      <div class="auth-tabs" role="tablist" aria-label="Account access">
        <button type="button" class="auth-tab" role="tab" id="signInTab" aria-controls="signInPanel" aria-selected="true">Sign In</button>
        <button type="button" class="auth-tab" role="tab" id="registerTab" aria-controls="registerPanel" aria-selected="false">Create Account</button>
      </div>
      <section id="signInPanel" role="tabpanel" aria-labelledby="signInTab">
        <form action="<?= e($basePath) ?>/login" method="post">
          <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
          <div class="form-icon">↗</div><span class="eyebrow">WELCOME BACK</span><h2>Sign in to Stockroom</h2><p class="muted">Use your assigned account to continue.</p>
          <label for="identity">Username or email</label><input id="identity" name="identity" required maxlength="254" autocomplete="username" placeholder="you@company.com">
          <label for="loginPassword">Password</label><div class="password-wrap"><input id="loginPassword" name="password" type="password" required autocomplete="current-password" placeholder="Enter your password"><button class="password-toggle" type="button" aria-label="Show password" aria-pressed="false"><svg class="eye-icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg><svg class="eye-off-icon" aria-hidden="true" viewBox="0 0 24 24" hidden><path d="m3 3 18 18M10.6 5.2A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a15.7 15.7 0 0 1-3.1 3.9M6.2 6.2C3.5 8 2 12 2 12s3.6 7 10 7a10 10 0 0 0 4-.8"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg></button></div>
          <button class="button button-primary button-wide auth-submit" type="submit">Sign in <span>→</span></button>
          <button class="button button-quiet button-wide demo-fill" id="fillDemoCredentials" type="button">Auto-fill demo admin credentials</button>
          <div class="login-footnote">Need access? Ask your Stockroom administrator to create an account.</div>
        </form>
      </section>
      <section id="registerPanel" role="tabpanel" aria-labelledby="registerTab" hidden>
        <form action="<?= e($basePath) ?>/register" method="post" class="password-form" id="publicRegistrationForm">
          <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
          <div class="form-icon">＋</div><span class="eyebrow">GET STARTED</span><h2>Create your account</h2><p class="muted">New accounts receive Staff access. An administrator can update your role later.</p>
          <label for="registerUsername">Username</label><input id="registerUsername" name="username" required minlength="3" maxlength="60" pattern="[A-Za-z0-9._\-]+" autocomplete="username" placeholder="Choose a username">
          <label for="registerEmail">Email</label><input id="registerEmail" name="email" type="email" required maxlength="254" autocomplete="email" placeholder="you@company.com">
          <label for="registerPassword">Password</label><div class="password-wrap"><input id="registerPassword" name="password" type="password" required minlength="12" maxlength="255" autocomplete="new-password" data-password placeholder="At least 12 characters"><button class="password-toggle" type="button" aria-label="Show password" aria-pressed="false"><svg class="eye-icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg><svg class="eye-off-icon" aria-hidden="true" viewBox="0 0 24 24" hidden><path d="m3 3 18 18M10.6 5.2A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a15.7 15.7 0 0 1-3.1 3.9M6.2 6.2C3.5 8 2 12 2 12s3.6 7 10 7a10 10 0 0 0 4-.8"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg></button></div>
          <div class="password-strength" aria-live="polite"><div class="strength-track"><span></span></div><small data-strength-label>Strength: Weak</small></div>
          <label for="registerConfirm">Confirm password</label><div class="password-wrap"><input id="registerConfirm" name="confirm_password" type="password" required minlength="12" maxlength="255" autocomplete="new-password" data-password-confirm placeholder="Type the password again"><button class="password-toggle" type="button" aria-label="Show password" aria-pressed="false"><svg class="eye-icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg><svg class="eye-off-icon" aria-hidden="true" viewBox="0 0 24 24" hidden><path d="m3 3 18 18M10.6 5.2A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a15.7 15.7 0 0 1-3.1 3.9M6.2 6.2C3.5 8 2 12 2 12s3.6 7 10 7a10 10 0 0 0 4-.8"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg></button></div>
          <small class="password-match" data-password-match aria-live="polite"></small>
          <small class="registration-duplicate" data-registration-duplicate aria-live="polite"></small>
          <button class="button button-primary button-wide auth-submit" type="submit">Create Staff account <span>→</span></button>
        </form>
      </section>
    </div>
  </div>
</section>
<script type="application/json" id="last-registered-identity"><?= json_encode($registeredIdentity, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
