<?php
/*
 * Shared sidebar for the Module 2 inventory pages.
 * The page loads dashboard.js to fill the navigation links by user role.
 */
?>
<aside class="side" aria-label="Primary navigation">
    <div class="brand text-lg mb-9">
        <img class="prism-logo" width="32" height="32" style="width:32px;height:32px;max-width:32px;max-height:32px;object-fit:contain;background:#fff;border-radius:8px;padding:2px;box-sizing:border-box;flex:none;" src="/prism_prototype/PRISM_PROTOTYPE/assets/prism-logo.png" alt="">
        <img class="prism-wordmark" width="136" height="42" style="width:136px;height:42px;max-width:136px;max-height:42px;object-fit:contain;display:block;flex:none;" src="/prism_prototype/PRISM_PROTOTYPE/assets/prism-wordmark-light.png" alt="PRISM Phone Repair Inventory Management">
    </div>

    <div class="session mb-5 px-2">
        <span class="text-[10px] font-bold tracking-widest text-slate-500">
            WORKSPACE
        </span>
        <div id="side-role" class="mt-1 text-sm text-white font-semibold">
            <?= inv_h($user['role'] ?? '') ?>
        </div>
    </div>

    <nav id="nav-list" class="flex-1" aria-label="Main navigation"></nav>

    <div class="mt-auto">
        <button
            id="signout-side"
            class="nav"
            type="button"
            onclick="logout()"
        >
            <svg
                width="18"
                height="18"
                viewBox="0 0 24 24"
                aria-hidden="true"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                stroke-linecap="round"
                stroke-linejoin="round"
            >
                <path d="M10 17l5-5-5-5m5 5H3"></path>
                <path d="M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7"></path>
            </svg>
            <span class="txt">Sign out</span>
        </button>
    </div>
</aside>