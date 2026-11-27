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

/** Smart Muslim invitation details form (bride side → Nikah card, groom side → Valima card).
 *  assets/smartform.js fills it, keeps the live preview in sync and writes JSON into input[name=content]. */
function smart_editor(array $c, string $side = ''): void
{
    $chips = function (string $for, array $vals): void {
        echo '<div class="sf-chips" data-for="' . e($for) . '">';
        foreach ($vals as $v) echo '<button type="button" class="chip" data-v="' . e($v) . '">' . e(str_replace("\n", ' · ', $v)) . '</button>';
        echo '</div>';
    };
    $fnFields = function (string $k) use ($chips): void {
        $nikah = $k === 'nikah'; ?>
      <div class="ed-grid2">
        <label class="ed-f"><small>📅 Date</small><input type="date" data-i="<?= $k ?>.date"></label>
        <div class="ed-f"><small>🌙 Hijri date <i>(auto — fix by a day if needed)</i></small>
          <div class="sf-hijri"><input data-i="<?= $k ?>.hijri" maxlength="80" placeholder="Pick the date first">
            <button type="button" class="icon-btn sm" data-hoff="<?= $k ?>:-1" title="One day earlier">−1</button>
            <button type="button" class="icon-btn sm" data-hoff="<?= $k ?>:1" title="One day later">+1</button></div></div>
      </div>
      <?php if ($nikah): ?>
        <label class="ed-f"><small>🕌 Nikah time</small><input data-i="nikah.time" maxlength="60" placeholder="After Namaz-e-Zohar"></label>
        <?php $chips('nikah.time', ['After Namaz-e-Zohar', 'After Namaz-e-Asr', 'After Namaz-e-Maghrib', 'After Namaz-e-Isha', 'After Namaz-e-Juma']); ?>
        <label class="ed-f"><small>🕌 Nikah at (masjid / place)</small><input data-i="nikah.venue" maxlength="120" placeholder="Jama Masjid Mahmoodia"></label>
        <label class="ed-f"><small>📍 Address</small><input data-i="nikah.address" maxlength="200" placeholder="Jalal Baba Nagar, MM Pahdi, Rajendra Nagar, Hyderabad."></label>
        <div class="ed-grid2">
          <label class="ed-f"><small>🍽️ Dinner time <i>(optional)</i></small><input type="time" data-i="nikah.dinner"></label>
          <label class="ed-f"><small>🏛️ Dinner venue</small><input data-i="nikah.dvenue" maxlength="120" placeholder="Marital Function Hall"></label>
        </div>
        <label class="ed-f"><small>📍 Dinner venue address</small><input data-i="nikah.daddress" maxlength="200" placeholder="Pillar No. 240, Opp. Fisheries Dept, Dairy Farm, Attapur, Hyderabad"></label>
      <?php else: ?>
        <div class="ed-grid2">
          <label class="ed-f"><small>🍽️ Dinner time</small><input type="time" data-i="valima.dinner"></label>
          <label class="ed-f"><small>🏛️ Venue</small><input data-i="valima.venue" maxlength="120" placeholder="O.S. Palace"></label>
        </div>
        <label class="ed-f"><small>📍 Venue address</small><input data-i="valima.address" maxlength="200" placeholder="Hashamabad, Chandrayangutta, Hyderabad."></label>
      <?php endif;
    };
    ?>
  <input type="hidden" name="content" id="contentJson" value="<?= e(json_attr($c)) ?>">
  <div class="sf" id="smartForm" data-side="<?= e($side ?: 'bride') ?>">

    <div class="ed-block sf-o1">
      <div class="ed-title"><span>1</span>Whose card is this? <em class="ed-ai">✨ Smart</em></div>
      <div class="sf-sides" role="radiogroup">
        <label><input type="radio" name="inv_side" value="bride"><span><i>👰</i><b>Bride side</b><small>Main: <b>Nikah</b> · box: Valima</small></span></label>
        <label><input type="radio" name="inv_side" value="groom"><span><i>🤵</i><b>Groom side</b><small>Main: <b>Valima</b> · box: Nikah</small></span></label>
      </div>
    </div>

    <div class="ed-block sf-o2">
      <div class="ed-title"><span>2</span>Bismillah &amp; elders</div>
      <label class="ed-f"><small>Top line</small><textarea data-i="top" rows="2" maxlength="160"></textarea></label>
      <?php $chips('top', ["In the name of Allah\nThe most beneficent and merciful", 'بسم الله الرحمن الرحيم', 'Bismillah-ir-Rahman-ir-Raheem', '786']); ?>
      <label class="ed-f"><small>Under the guardianship of — one line each <i>(optional, leave empty to hide)</i></small>
        <textarea data-i="guardians" rows="4" maxlength="500" placeholder="Hazrath Syed … Sahab Qibla&#10;&amp;&#10;Mrs. … Begum Saheba (Dadi)&#10;W/o Late Mohammed … Sahab"></textarea></label>
      <label class="ed-f"><small>Heading for that list</small><input data-i="guard_label" maxlength="60"></label>
    </div>

    <div class="ed-block sf-o3">
      <div class="ed-title"><span>3</span><b data-sl="hosts">Parents who invite</b></div>
      <label class="ed-f"><small data-sl="hostsLbl">Parents' names</small><input data-i="hosts" maxlength="200" placeholder="Mrs. &amp; Mr. Mohammed Aleem Hussain"></label>
      <label class="ed-f"><small>Invitation line</small><textarea data-i="invite" rows="2" maxlength="200"></textarea></label>
      <div class="ed-grid2">
        <label class="ed-f"><small>Occasion</small><input data-i="title" maxlength="60"></label>
        <label class="ed-f"><small>Relation line</small><input data-i="relation" maxlength="60"></label>
      </div>
    </div>

    <div class="ed-block sf-o4">
      <div class="ed-title"><span>4</span>Bride &amp; Groom</div>
      <div class="sf-couple">
        <div class="sf-person" data-who="bride">
          <div class="sub-lbl">👰 <span data-sl="brideLbl">Bride</span></div>
          <div class="ed-grid2">
            <label class="ed-f"><small>Name</small><input data-i="bride" maxlength="60" placeholder="Maryam Begum"></label>
            <label class="ed-f"><small>Qualification <i>(optional)</i></small><input data-i="bride_q" maxlength="40" placeholder="B.Tech"></label>
          </div>
          <label class="ed-f sf-par"><small>Bride's father <i>(printed as “D/o …”)</i></small><input data-i="bride_parent" maxlength="160" placeholder="Mr. … Sahab"></label>
        </div>
        <div class="sf-person" data-who="groom">
          <div class="sub-lbl">🤵 <span data-sl="groomLbl">Groom</span></div>
          <div class="ed-grid2">
            <label class="ed-f"><small>Name</small><input data-i="groom" maxlength="60" placeholder="Gulam Fahad Ahmed"></label>
            <label class="ed-f"><small>Qualification <i>(optional)</i></small><input data-i="groom_q" maxlength="40" placeholder="MBA"></label>
          </div>
          <label class="ed-f sf-par"><small>Groom's father <i>(printed as “S/o …”)</i></small><input data-i="groom_parent" maxlength="160" placeholder="Mr. Gulam Maqbool Ahmed Sahab"></label>
        </div>
      </div>
    </div>

    <div class="ed-block sf-fn" data-fn="nikah">
      <div class="ed-title"><span>5</span><b data-sl="nikahT">Nikah</b></div>
      <label class="sf-toggle sf-boxtoggle"><input type="checkbox" data-i="box"> Show Nikah details in the small side box</label>
      <div class="sf-fnbody"><?php $fnFields('nikah'); ?></div>
    </div>

    <div class="ed-block sf-fn" data-fn="valima">
      <div class="ed-title"><span>6</span><b data-sl="valimaT">Valima</b></div>
      <label class="sf-toggle sf-boxtoggle"><input type="checkbox" data-i="box"> Show Valima details in the small side box</label>
      <div class="sf-fnbody"><?php $fnFields('valima'); ?></div>
    </div>

    <div class="ed-block sf-o9">
      <div class="ed-title"><span>7</span>Closing</div>
      <label class="sf-toggle"><input type="checkbox" data-i="insha"> Print “IN SHA ALLAH” above the date</label>
      <label class="ed-f"><small>Closing line</small><input data-i="closing" maxlength="200"></label>
      <?php $chips('closing', ['With Best Compliments From : Near & Dear', 'Duas & Regards : All Family Members', 'Awaiting your gracious presence', 'Your presence & duas are our gift']); ?>
      <label class="ed-f"><small>RSVP / contact <i>(optional)</i></small><input data-i="rsvp" maxlength="200" placeholder="Contact: +91 98xxxxxx10"></label>
    </div>
  </div>
<?php }
