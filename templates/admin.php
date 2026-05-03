<?php /** @var array $_ */ ?>
<div id="talk-open-rooms-admin" class="section">
    <h2><?php p($l->t('Talk OpenRooms')) ?></h2>

    <?php if (!empty($_['saved'])): ?>
        <div class="success"><?php p($l->t('Settings saved.')) ?></div>
    <?php endif ?>

    <p class="settings-hint">
        <?php p($l->t('OpenRooms are Discord-style voice channels. When enabled, users auto-join the call immediately upon entering the room — no "Start call" dialog, no ringing.')) ?>
    </p>

    <p class="settings-hint">
        ⚠️ <?php p($l->t('E2EE note: When a new user joins an empty OpenRoom, encryption keys are renegotiated. This is normal, secure behavior — rekeying on join is standard in any E2EE system.')) ?>
    </p>

    <form method="post" action="<?php p(\OC::$server->getURLGenerator()->linkToRoute('talk_open_rooms.Admin.save')) ?>">
        <input type="hidden" name="requesttoken" value="<?php p(\OCP\Util::callRegister()) ?>">

        <p>
            <label for="default_keepalive"><?php p($l->t('Default keepalive (seconds, 0 = indefinite)')) ?></label><br>
            <input type="number" id="default_keepalive" name="default_keepalive"
                   min="0"
                   value="<?php p($_['default_keepalive'] ?? 300) ?>">
            <em><?php p($l->t('How long to show the room as "opening" after the last user leaves. 0 = always ready.')) ?></em>
        </p>

        <button type="submit" class="button"><?php p($l->t('Save')) ?></button>
    </form>
</div>