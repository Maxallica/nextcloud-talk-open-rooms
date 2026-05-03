<?php /** @var array $_ */ ?>
<div id="talk-open-rooms-admin" class="section">
    <h2><?php p($l->t('Talk OpenRooms')) ?></h2>

    <?php if (!empty($_['saved'])): ?>
        <div class="msg success"><?php p($l->t('Settings saved.')) ?></div>
    <?php endif ?>

    <p class="settings-hint">
        <?php p($l->t('OpenRooms are Discord-style persistent rooms. If enabled by a moderator, users can instantly join call/camera/screen share even when alone.')) ?>
    </p>

    <p class="settings-hint">
        ⚠️ <?php p($l->t('E2EE: Rekeying on join is expected and secure behavior.')) ?>
    </p>

    <form method="post"
          action="<?php p(\OC::$server->getURLGenerator()->linkToRoute('talk_open_rooms.Admin.save')) ?>">
        <?php p(\OCP\Util::callRegister()) ?>

        <button type="submit" class="button primary">
            <?php p($l->t('Save')) ?>
        </button>
    </form>
</div>
