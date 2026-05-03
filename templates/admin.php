<?php /** @var array $_ */ ?>
<div id="talk-open-rooms-admin" class="section">
    <h2><?php p($l->t('Talk OpenRooms')) ?></h2>

    <?php if (!empty($_['saved'])): ?>
        <div class="msg success"><?php p($l->t('Settings saved.')) ?></div>
    <?php endif ?>

    <p class="settings-hint">
        <?php p($l->t('OpenRooms are Discord-style persistent voice channels. Moderators enable them per room. Users auto-join the call on entry — no "Start call" dialog, no ringing.')) ?>
    </p>

    <p class="settings-hint">
        ⚠️ <?php p($l->t('E2EE: When a user joins an empty OpenRoom, encryption keys renegotiate. This is normal, secure behaviour — standard in all E2EE systems.')) ?>
    </p>

    <form method="post"
          action="<?php p(\OC::$server->getURLGenerator()->linkToRoute('talk_open_rooms.Admin.save')) ?>">
        <?php p(\OCP\Util::callRegister()) ?>

        <p>
            <label for="default_keepalive">
                <?php p($l->t('Default keepalive (seconds, 0 = forever)')) ?>
            </label><br>
            <input type="number" id="default_keepalive" name="default_keepalive"
                   min="0" style="width:120px"
                   value="<?php p($_['default_keepalive'] ?? 300) ?>">
            <em><?php p($l->t('How long after last user leaves before the room is considered "closed". 0 = never.')) ?></em>
        </p>

        <button type="submit" class="button primary">
            <?php p($l->t('Save')) ?>
        </button>
    </form>
</div>
