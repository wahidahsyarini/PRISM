
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">

  <title>PRISM - Log In</title>

  <!-- Google Fonts -->
  <link
    href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Space+Mono:wght@700&display=swap"
    rel="stylesheet"
  >

  <!-- Tailwind CSS -->
  <script src="https://cdn.tailwindcss.com/3.4.17"></script>

  <!-- PRISM CSS -->
  <link rel="stylesheet" href="css/style.css?v=prism-login-creative-2">
  <link rel="stylesheet" href="css/workspace-polish.css?v=forms-standard-1">

  <!-- Lucide Icons -->
  <script src="https://cdn.jsdelivr.net/npm/lucide@0.577.0/dist/umd/lucide.min.js"></script>
</head>

<body>

  <!-- LOGIN PAGE -->
  <section id="login-view" class="login">

    <aside class="login-story" aria-label="PRISM workspace introduction">
      <div class="story-copy">
        <span class="story-kicker"><i></i> INVENTORY, IN FOCUS</span>
        <h2>Every part.<br><em>In control.</em></h2>
        <p>Track stock, spot low parts early, and keep your repair shop ready for every job.</p>
      </div>
      <div class="story-visual" aria-hidden="true">
        <div class="visual-ring ring-a"></div><div class="visual-ring ring-b"></div>
        <div class="visual-phone"><span class="phone-speaker"></span><span class="phone-glint">✦</span><span class="phone-home"></span></div>
        <div class="visual-chip chip-stock"><span class="chip-icon">▦</span><span><b>PARTS READY</b><small>Inventory in sync</small></span><i></i></div>
        <div class="visual-chip chip-repair"><span class="chip-icon">⌁</span><span><b>REPAIR FLOW</b><small>Work moving forward</small></span><i></i></div>
        <span class="visual-star star-a">✳</span><span class="visual-star star-b">✦</span>
      </div>
      <div class="story-footer"><span>BUILT FOR THE PEOPLE WHO FIX IT</span></div>
    </aside>

    <main
      class="login-card text-center"
      aria-labelledby="login-title"
    >

      <!-- PRISM LOGO -->
      <div class="brand text-slate-900 text-xl mb-8">
        <img class="prism-logo" width="52" height="52" style="width:52px;height:52px;max-width:52px;max-height:52px;object-fit:contain;background:#fff;border-radius:8px;padding:2px;box-sizing:border-box;flex:none;" src="/prism_prototype/PRISM_PROTOTYPE/assets/prism-logo.png" alt="">
        <img class="prism-wordmark" width="136" height="42" style="width:136px;height:42px;max-width:136px;max-height:42px;object-fit:contain;display:block;flex:none;" src="/prism_prototype/PRISM_PROTOTYPE/assets/prism-wordmark-dark.png" alt="PRISM Phone Repair Inventory Management">
      </div>

      <!-- HEADER -->
      

      <h1
        id="login-title"
        class="text-3xl font-bold mb-3"
        style="color:#172033"
      >
        Log in to PRISM
      </h1>

      <p class="text-slate-600 mb-6">
        Securely access the PRISM workspace.
      </p>

      <!-- LOGIN FORM -->
      <form id="login-form" class="space-y-4">

      <!-- USERNAME -->
        <div class="mt-4 text-left">

          <label
            class="label"
            for="demo-username"
          >
            Username <span class="required-mark" aria-hidden="true">*</span>
          </label>

          <input
            id="demo-username"
            name="username"
            class="field"
            type="text"
            autocomplete="username"
            placeholder="username@prism"
            required
          >

        </div>

        <!-- ROLE DROPDOWN -->
        <div class="mt-4 text-left">

          <label class="label" for="login-role">Select Role <span class="required-mark" aria-hidden="true">*</span></label>

<select id="login-role" name="role" class="field" required>
  <option value="" disabled selected>Select your role</option>
  <option value="Shop Admin">Shop Admin</option>
  <option value="Technician">Technician</option>
  <option value="Salesperson">Salesperson</option>
</select>
            

        </div>


        <!-- PASSWORD -->
        <div class="mt-4 text-left">

          <label
            class="label"
            for="password"
          >
            Password <span class="required-mark" aria-hidden="true">*</span>
          </label>

          <input
            id="password"
            name="password"
            class="field"
            type="password"
            autocomplete="current-password"
            placeholder="Enter your password"
            required
          >

        </div>

        <!-- LOGIN FEEDBACK -->
        <p
          id="login-feedback"
          class="text-sm mt-3 min-h-[20px]"
          aria-live="polite"
        ></p>

        <!-- LOGIN BUTTON -->
        <button
          class="btn primary w-full mt-3"
          type="submit"
        >
          Log In
        </button>

      </form>

    </main>

  </section>

  <!-- OVERLAY -->
  <div id="overlay-root" class="hidden"></div>

  <!-- TOAST -->
  <div id="toast-root" aria-live="polite"></div>

  <!-- LOGIN JAVASCRIPT -->
  <script src="js/login.js"></script>

</body>
</html>
