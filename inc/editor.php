<?php
declare(strict_types=1);

/** The card content form (shared by the printed-card customiser and the free e-invite editor).
 *  assets/editor.js keeps it in sync with the live preview and writes JSON into input[name=content]. */
function content_editor(array $c, string $style = 'modern', bool $digital = false): void
{ ?>
  <input type="hidden" name="content" id="contentJson" value="<?= e(json_attr($c)) ?>">

  <div class="ed-block">
    <div class="ed-title"><span>1</span>Couple</div>
    <div class="ed-grid2">
      <label class="ed-f"><small>Bride's name</small><input data-c="bride" maxlength="60" placeholder="e.g. Ayesha"></label>
      <label class="ed-f"><small>Groom's name</small><input data-c="groom" maxlength="60" placeholder="e.g. Fahad"></label>
      <label class="ed-f"><small>Bride's family <i>(optional)</i></small><textarea data-c="bride_family" rows="2" maxlength="160" placeholder="D/o Mr. &amp; Mrs. …"></textarea></label>
      <label class="ed-f"><small>Groom's family <i>(optional)</i></small><textarea data-c="groom_family" rows="2" maxlength="160" placeholder="S/o Mr. &amp; Mrs. …"></textarea></label>
      <label class="ed-f"><small>With the blessings of <i>(optional)</i></small><input data-c="blessing" maxlength="200" placeholder="Late Mr. &amp; Mrs. … / Grandparents"></label>
      <label class="ed-f"><small>Hosted by <i>(optional)</i></small><input data-c="hosts" maxlength="200" placeholder="Mrs. &amp; Mr. Mohammed …"></label>
    </div>
  </div>

  <div class="ed-block">
    <div class="ed-title"><span>2</span>Wording <em class="ed-ai">✨ Smart</em></div>
    <div class="ed-smart">
      <select id="edStyle" aria-label="Wording style">
        <?php foreach (['islamic' => '🌙 Islamic', 'hindu' => '🪔 Hindu', 'christian' => '✝️ Christian', 'sikh' => '☬ Sikh', 'modern' => '✨ Modern', 'formal' => '🎩 Formal'] as $k => $l): ?>
          <option value="<?= $k ?>" <?= $k === $style ? 'selected' : '' ?>><?= $l ?></option>
        <?php endforeach; ?>
      </select>
      <button type="button" class="btn btn-primary" id="edGen">✨ Write it for me</button>
      <button type="button" class="btn btn-soft" id="edNext" title="Another version">🎲</button>
    </div>
    <label class="ed-f"><small>Top line</small><input data-c="headline" maxlength="120" placeholder="e.g. Bismillah / Shubh Vivah / Save the Date"></label>
    <label class="ed-f"><small>Invitation line</small><textarea data-c="intro" rows="2" maxlength="300"></textarea></label>
    <label class="ed-f"><small>Message</small><textarea data-c="message" rows="3" maxlength="600"></textarea></label>
  </div>

  <div class="ed-block">
    <div class="ed-title"><span>3</span>Functions</div>
    <div id="edEvents" class="ed-events"></div>
    <div class="ed-quick" id="edQuick"></div>
    <button type="button" class="btn btn-soft btn-block" id="edAddEv">➕ Add function</button>
  </div>

  <div class="ed-block">
    <div class="ed-title"><span>4</span>Closing</div>
    <label class="ed-f"><small>RSVP / contact</small><input data-c="rsvp" maxlength="200" placeholder="RSVP: Imran +91 98xxxxxx"></label>
    <label class="ed-f"><small>Closing line</small><input data-c="closing" maxlength="200" placeholder="With best compliments from…"></label>
    <label class="ed-f"><small>Hashtag <i>(optional)</i></small><input data-c="hashtag" maxlength="40" placeholder="#AyeshaWedsFahad"></label>
  </div>
  <?php if ($digital): ?>
  <div class="ed-block">
    <div class="ed-title"><span>✦</span>Guest info <em class="ed-ai">optional</em></div>
    <div class="ed-grid2">
      <label class="ed-f"><small>👗 Dress code — women</small><input data-c="dress_women" maxlength="160" placeholder="Pastel or jewel tones"></label>
      <label class="ed-f"><small>🤵 Dress code — men</small><input data-c="dress_men" maxlength="160" placeholder="Sherwani or formal suit"></label>
    </div>
    <label class="ed-f"><small>🚌 Travel / parking</small><textarea data-c="travel" rows="2" maxlength="300" placeholder="Valet parking available · Shuttle from … at 7 PM"></textarea></label>
    <label class="ed-f"><small>🏨 Stay</small><textarea data-c="stay" rows="2" maxlength="300" placeholder="Rooms booked at … for outstation guests"></textarea></label>
    <label class="ed-f"><small>🎁 Gifts</small><textarea data-c="gifts" rows="2" maxlength="300" placeholder="Your duas and presence are our greatest gift"></textarea></label>
  </div>
  <?php endif; ?>
<?php }

/** Colour / theme picker. */
function theme_picker(string $current): void
{ ?>
  <div class="theme-pick" id="themePick" role="radiogroup" aria-label="Card colours">
    <?php foreach (CARD_THEMES as $k => [$name, $bg, $acc]): ?>
      <label title="<?= e($name) ?>"><input type="radio" name="theme" value="<?= $k ?>" <?= $k === $current ? 'checked' : '' ?>>
        <span style="background:linear-gradient(135deg,<?= $bg ?> 55%,<?= $acc ?> 55%)"></span><small><?= e($name) ?></small></label>
    <?php endforeach; ?>
  </div>
<?php }

/** Example content so previews never look empty. */
function sample_content(): array
{
    return clean_content([
        'headline' => 'Together with their families',
        'intro'    => 'request the honour of your presence at the wedding of',
        'bride'    => 'Ayesha', 'groom' => 'Fahad',
        'message'  => 'Your presence will make our celebration complete.',
        'events'   => [
            ['name' => 'Mehndi', 'date' => date('Y-m-d', strtotime('+60 days')), 'time' => '18:00', 'venue' => 'Rose Garden Lawns'],
            ['name' => 'Wedding', 'date' => date('Y-m-d', strtotime('+61 days')), 'time' => '19:30', 'venue' => 'Grand Palace Hall'],
        ],
        'closing'  => 'With best compliments',
    ]);
}
