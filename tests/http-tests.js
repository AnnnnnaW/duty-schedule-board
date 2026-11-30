// Admin request tests against a running WordPress (not shipped with the plugin).
// Prepare the site first with tests/http-fixture.php, then:
//   DSB_BASE=http://localhost:8081 DSB_PAGE=/?page_id=N node http-tests.js
// The fixed dates (October 2026) assume the tests run in November 2026.
const { chromium } = require('playwright');
const B = process.env.DSB_BASE || 'http://localhost:8080';
const PAGE = process.env.DSB_PAGE || '/?page_id=8';
let pass = 0; const fail = [];
const ok = (c, l) => (c ? pass++ : fail.push(l));

async function login(ctx, user, pw) {
  const p = await ctx.newPage();
  await p.goto(B + '/wp-login.php'); await p.fill('#user_login', user); await p.fill('#user_pass', pw); await p.click('#wp-submit'); await p.waitForLoadState();
  return p;
}
const nonceFrom = async (p, sel) => p.getAttribute(sel + ' input[name="_wpnonce"]', 'value');
async function post(ctx, url, form) {
  const r = await ctx.request.post(B + url, { form, maxRedirects: 0, failOnStatusCode: false });
  return { status: r.status(), loc: r.headers()['location'] || '', body: await r.text() };
}

(async () => {
  const b = await chromium.launch(process.env.DSB_CHROME ? { executablePath: process.env.DSB_CHROME } : {});

  // ---------- permissions
  for (const [u, allowed] of [['author1', false], ['editor1', true]]) {
    const ctx = await b.newContext(); const p = await login(ctx, u, 'pass');
    for (const pg of ['dutysched-calendar', 'dutysched-rules', 'dutysched-calendars', 'dutysched-settings']) {
      const r = await p.goto(B + '/wp-admin/admin.php?page=' + pg);
      const denied = r.status() >= 400 || (await p.content()).includes('not allowed');
      ok(allowed ? !denied : denied, `${u} ${pg} allowed=${allowed} got denied=${denied}`);
    }
    // forged POST without a valid nonce never changes anything
    const r = await post(ctx, '/wp-admin/admin.php?page=dutysched-calendars', { dutysched_cal_action: 'add', calendar_name: 'Forged', _wpnonce: 'bad' });
    ok(r.status >= 400, `${u} forged POST rejected (${r.status})`);
    await ctx.close();
  }

  const ctx = await b.newContext(); const p = await login(ctx, 'admin', 'admin');
  const errs = []; p.on('pageerror', e => errs.push(e.message));

  // ---------- calendar page
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-calendar&cal=1&ym=2026-10');
  const n = await nonceFrom(p, '#dsb-day-dialog form');
  let r = await post(ctx, '/wp-admin/admin.php?page=dutysched-calendar', { _wpnonce: 'nope', dutysched_ym: '2026-10', cal: '1', dutysched_action: 'save_day', dutysched_date: '2026-10-09', 'slot[am][note]': 'x' });
  ok(r.status === 403, 'bad nonce 403 (' + r.status + ')');
  r = await post(ctx, '/wp-admin/admin.php?page=dutysched-calendar', { _wpnonce: n, dutysched_ym: '2026-10', cal: '999', dutysched_action: 'save_day', dutysched_date: '2026-10-09', 'slot[am][note]': 'x' });
  ok(r.status === 400 && (r.body.includes('no longer exists') || r.body.includes('存在しません')), 'deleted calendar refused (' + r.status + ')');
  r = await post(ctx, '/wp-admin/admin.php?page=dutysched-calendar', { _wpnonce: n, dutysched_ym: '2026-10', cal: '1', dutysched_action: 'save_day', dutysched_date: '2026-11-09', 'slot[am][note]': 'sneaky' });
  ok(r.status === 302 && !r.loc.includes('day_saved'), 'date outside the posted month ignored');
  r = await post(ctx, '/wp-admin/admin.php?page=dutysched-calendar', { _wpnonce: n, dutysched_ym: '2026-1x', cal: '1', dutysched_action: 'save_day' });
  ok(r.status >= 400 || r.body.includes('Invalid month') || r.body.includes('不正'), 'bad month refused (' + r.status + ')');
  r = await post(ctx, '/wp-admin/admin.php?page=dutysched-calendar', { _wpnonce: n, dutysched_ym: '2026-10', cal: '1', dutysched_action: 'save_day', dutysched_date: '2026-10-09', 'slot[am][note]': 'メモ', 'slot[am][staff][]': ['abc', '-5', '999999'] });
  ok(r.status === 302 && r.loc.includes('day_saved'), 'save_day with junk ids accepted');
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-calendar&cal=1&ym=2026-10');
  const data = JSON.parse(await p.textContent('#dsb-month-data'));
  ok(JSON.stringify(data.days['2026-10-09'].slots.am.staff) === '[]' && data.days['2026-10-09'].slots.am.note === 'メモ', 'junk ids dropped, note kept');
  const html = await p.content();
  ok(!html.includes('<script>alert(9)'), 'staff name with </script> does not break out of the page');
  ok(Object.values(data.names).some(nm => nm.includes('<script>alert(9)')), 'name intact inside data');
  ok(errs.length === 0, 'no JS errors: ' + errs.join(' | '));

  // Enter in the note field saves the day.
  await p.click('.dsb-day[data-date="2026-10-16"]');
  await p.fill('.dsb-edit-slot[data-period="pm"] .dsb-edit-slot__note', 'エンター');
  await Promise.all([p.waitForNavigation(), p.press('.dsb-edit-slot[data-period="pm"] .dsb-edit-slot__note', 'Enter')]);
  ok(p.url().includes('day_saved') && (await p.textContent('.dsb-day[data-date="2026-10-16"]')).includes('エンター'), 'Enter in a note saves the day');
  // Out-of-range months are clamped.
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-calendar&cal=1&ym=2031-01');
  ok((await p.inputValue('.dsb-jump input[type=month]')) <= (await p.getAttribute('.dsb-jump input[type=month]', 'max')), 'far month clamped');
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-calendar&cal=777');
  ok((await p.textContent('.dsb-tabs .nav-tab-active')).includes('茅ヶ崎院'), 'unknown ?cal= shows the default calendar');

  // ---------- rules page
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-rules&cal=2');
  const rn = await nonceFrom(p, 'form.dsb-rule-form');
  const otherRule = await (async () => { await p.goto(B + '/wp-admin/admin.php?page=dutysched-rules&cal=1'); return p.getAttribute('.dsb-rule-table input[name="rule_id"]', 'value'); })();
  r = await post(ctx, '/wp-admin/admin.php?page=dutysched-rules', { _wpnonce: rn, cal: '2', rule_id: otherRule, dutysched_rule_action: 'delete' });
  ok(r.loc.includes('rule_missing'), 'cannot delete a rule of another calendar via its id');
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-rules&cal=1');
  ok(await p.locator(`.dsb-rule-table input[name="rule_id"][value="${otherRule}"]`).count() === 1, 'that rule still exists');
  r = await post(ctx, '/wp-admin/admin.php?page=dutysched-rules', { _wpnonce: rn, cal: '2', rule_id: '0', dutysched_rule_action: 'delete' });
  ok(r.status === 302 && !r.loc.includes('rule_added'), 'delete with no id does not create anything');
  r = await post(ctx, '/wp-admin/admin.php?page=dutysched-rules', { _wpnonce: rn, cal: '2', rule_id: '0', dutysched_rule_action: 'save', 'rule[weekdays][]': ['x'], 'rule[periods][]': 'am', 'rule[note]': 'n', 'rule[start_date]': '2026-10-01' });
  ok(r.status === 200 && r.body.includes('notice-error'), 'junk weekday -> validation error, not Sunday');
  ok(!/name="rule\[weekdays\]\[\]" value="0"\s+checked/.test(r.body), 'Sunday not ticked after the error');
  r = await post(ctx, '/wp-admin/admin.php?page=dutysched-rules', { _wpnonce: rn, cal: '2', rule_id: '0', dutysched_rule_action: 'save', 'rule[weekdays][]': '2', 'rule[periods][]': 'am', 'rule[note]': 'keep me', 'rule[start_date]': '2026-10-01', 'rule[end_date]': '2026-09-01' });
  ok(r.status === 200 && r.body.includes('keep me') && r.body.includes('2026-09-01'), 'typed values kept after an error');

  // ---------- calendars page
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-calendars');
  const cn = await nonceFrom(p, 'form.dsb-cal-add');
  ok(await p.locator('.dsb-cal-card.is-default button[value="delete"]').count() === 0, 'no delete button on the default calendar');
  r = await post(ctx, '/wp-admin/admin.php?page=dutysched-calendars', { _wpnonce: cn, dutysched_cal_action: 'delete', calendar_id: '1' });
  ok(r.loc.includes('calendar_default'), 'deleting the default refused');
  r = await post(ctx, '/wp-admin/admin.php?page=dutysched-calendars', { _wpnonce: cn, dutysched_cal_action: 'add', calendar_name: '   ' });
  ok(r.loc.includes('calendar_name'), 'blank name refused');
  r = await post(ctx, '/wp-admin/admin.php?page=dutysched-calendars', { _wpnonce: cn, dutysched_cal_action: 'default', calendar_id: '999' });
  ok(r.loc.includes('calendar_missing'), 'unknown default refused');
  r = await post(ctx, '/wp-admin/admin.php?page=dutysched-calendars', { _wpnonce: cn, dutysched_cal_action: 'add', calendar_name: 'テスト院' });
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-calendars');
  const newId = await p.locator('.dsb-cal-card').last().locator('input[name="calendar_id"]').getAttribute('value');
  r = await post(ctx, '/wp-admin/admin.php?page=dutysched-calendars', { _wpnonce: cn, dutysched_cal_action: 'delete', calendar_id: newId });
  ok(r.loc.includes('cal_deleted'), 'non-default calendar deleted');

  // ---------- slot mode switch
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-settings');
  await p.check('input[name="dutysched[slot_mode]"][value="allday"]'); await p.click('button[name="dutysched_settings_submit"]'); await p.waitForLoadState();
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-calendar&cal=1&ym=2026-10');
  ok(await p.locator('#dsb-day-dialog .dsb-edit-slot').count() === 1, 'all-day mode: one slot in the dialog');
  ok((await p.textContent('.dsb-day[data-date="2026-10-19"]')).includes('佐藤'), 'all-day mode: rule people still shown');
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-rules&cal=1');
  ok(!(await p.content()).includes('午前 / 午後'), 'all-day mode: rule list without AM/PM');
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-settings');
  await p.check('input[name="dutysched[slot_mode]"][value="am_pm"]'); await p.click('button[name="dutysched_settings_submit"]'); await p.waitForLoadState();

  // ---------- publishing next month
  const nextYm = await p.evaluate(() => { const d = new Date(); d.setDate(1); d.setMonth(d.getMonth() + 1); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0'); });
  p.on('dialog', d => d.accept());
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-calendar&cal=1');
  ok(await p.locator('.dsb-publish-reminder').count() === 1, 'this month: reminder that next month is not public');
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-calendar&cal=1&ym=' + nextYm);
  ok(await p.locator('.dsb-publish.is-hidden').count() === 1, 'next month shows as not public');
  let front = await (await ctx.request.get(B + PAGE)).text();
  ok(!/id="dutysched-calendar"[\s\S]*?dsb-calendar__nav--next" href/.test(front.split('dutysched-calendar-hiratsuka')[0]), 'site: no next link before publishing');
  await Promise.all([p.waitForNavigation(), p.click('.dsb-publish button[value="publish"]')]);
  ok(p.url().includes('published') && await p.locator('.dsb-publish.is-published').count() === 1, 'publish button works');
  front = await (await ctx.request.get(B + PAGE)).text();
  ok(/dsb-calendar__nav--next" href/.test(front.split('dutysched-calendar-hiratsuka')[0]), 'site: next link after publishing');
  front = await (await ctx.request.get(B + PAGE + '&dutysched_month_hiratsuka=' + nextYm)).text();
  ok(!/dsb-calendar__nav--next" href/.test(front.split('dutysched-calendar-hiratsuka')[1]), 'other clinic still hidden');
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-calendar&cal=1');
  ok(await p.locator('.dsb-publish-reminder').count() === 0, 'reminder gone once published');
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-calendar&cal=1&ym=' + nextYm);
  await Promise.all([p.waitForNavigation(), p.click('.dsb-publish button[value="unpublish"]')]);
  front = await (await ctx.request.get(B + PAGE)).text();
  ok(!/dsb-calendar__nav--next" href/.test(front.split('dutysched-calendar-hiratsuka')[0]), 'hide again works');
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-calendar&cal=1');
  r = await post(ctx, '/wp-admin/admin.php?page=dutysched-calendar', { _wpnonce: await nonceFrom(p, '.dsb-month-tools'), dutysched_ym: nextYm, cal: '999', dutysched_action: 'publish' });
  ok(r.status === 400, 'publish for a deleted calendar refused');

  // ---------- current month not published -> "being prepared"
  const nowYm = await p.evaluate(() => { const d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0'); });
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-calendar&cal=2&ym=' + nowYm);
  ok(await p.locator('.dsb-publish.is-published').count() === 1, 'current month: published bar shown');
  await Promise.all([p.waitForNavigation(), p.click('.dsb-publish button[value="unpublish"]')]);
  ok(await p.locator('.dsb-publish.is-urgent').count() === 1, 'current month unpublished: urgent bar');
  front = await (await ctx.request.get(B + PAGE)).text();
  const hira = front.split('平塚院</h2>')[1] || '';
  ok(hira.includes('dsb-pending') && !hira.includes('dsb-calendar__table'), 'site: Hiratsuka shows being prepared');
  ok(!(front.split('平塚院</h2>')[0]).includes('dsb-pending'), 'site: Chigasaki unaffected');
  await p.goto(B + '/wp-admin/');
  ok((await p.locator('.dsb-pending-notice').count()) === 1 && (await p.textContent('.dsb-pending-notice')).includes('平塚院'), 'dashboard warns about Hiratsuka');
  await p.goto(B + '/wp-admin/edit.php');
  ok((await p.locator('.dsb-pending-notice').count()) === 0, 'no warning on unrelated screens');
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-calendar&cal=2&ym=' + nowYm);
  await Promise.all([p.waitForNavigation(), p.click('.dsb-publish button[value="publish"]')]);
  await p.goto(B + '/wp-admin/');
  ok((await p.locator('.dsb-pending-notice').count()) === 0, 'warning gone after publishing');
  await p.screenshot({ path: 'h-dash.png' });

  // ---------- front
  const fr = await ctx.request.get(B + PAGE + '&dutysched_month=%3Cscript%3E');
  ok(fr.status() === 200 && !(await fr.text()).includes('<script>alert(9)'), 'front: script param ignored, names escaped');

  // ---------- registering through the screens: category colour, person details
  // A category with a colour (the picker hides the real field, so set it through its API).
  await p.goto(B + '/wp-admin/edit-tags.php?taxonomy=dutysched_group&post_type=dutysched_staff');
  await p.fill('#tag-name', '内科テスト');
  await p.waitForSelector('.wp-picker-container', { timeout: 60000 });
  await p.evaluate(() => jQuery('#dutysched_color').wpColorPicker('color', '#3b82f6'));
  await p.click('#submit');
  await p.waitForSelector('#the-list tr:has-text("内科テスト")', { timeout: 60000 });
  ok((await p.textContent('#the-list tr:has-text("内科テスト")')).includes('#3b82f6'), 'category saved with its colour');
  await p.goto(B + '/wp-admin/edit-tags.php?taxonomy=dutysched_group&post_type=dutysched_staff');
  await p.fill('#tag-name', '外科テスト');
  await p.click('#submit');
  await p.waitForSelector('#the-list tr:has-text("外科テスト")', { timeout: 60000 });
  ok((await p.textContent('#the-list tr:has-text("外科テスト")')).includes('—'), 'category without a colour');

  // A person: role, profile link with #anchor, two categories, the colour from the first.
  await p.goto(B + '/wp-admin/post-new.php?post_type=dutysched_staff');
  await p.fill('#title', '新人テスト');
  await p.fill('#dutysched_role', '医師');
  await p.fill('#dutysched_url', 'https://example.com/doctor/#shinjin');
  await p.check('#dutysched_groupchecklist label:has-text("内科テスト") input');
  await p.check('#dutysched_groupchecklist label:has-text("外科テスト") input');
  await Promise.all([p.waitForNavigation(), p.click('#publish')]);
  ok(await p.inputValue('#dutysched_url') === 'https://example.com/doctor/#shinjin', 'profile URL with #anchor kept');
  ok(await p.locator('select[name="dutysched_color_term"]').count() === 1, 'colour choice offered for two categories');
  const staffId = new URL(p.url()).searchParams.get('post');
  // Choose the category without a colour on purpose: no colour then.
  await p.selectOption('select[name="dutysched_color_term"]', { label: '外科テスト' });
  await Promise.all([p.waitForNavigation(), p.click('#publish')]);
  // An unsafe link is dropped.
  await p.fill('#dutysched_url', 'javascript:alert(1)');
  await Promise.all([p.waitForNavigation(), p.click('#publish')]);
  ok(await p.inputValue('#dutysched_url') === '', 'javascript: link not saved');
  await p.fill('#dutysched_url', 'https://example.com/doctor/#shinjin');
  await Promise.all([p.waitForNavigation(), p.click('#publish')]);

  // Put the person on a day through the day dialog, then look at the site.
  const ym = nowYm;
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-calendar&cal=1&ym=' + ym);
  await p.click(`.dsb-day[data-date="${ym}-27"]`);
  await p.selectOption('.dsb-edit-slot[data-period="am"] .dsb-edit-slot__add', staffId);
  await Promise.all([p.waitForNavigation(), p.click('#dsb-day-dialog button[type="submit"]')]);
  ok(p.url().includes('day_saved'), 'day saved through the dialog');
  front = await (await ctx.request.get(B + PAGE)).text();
  ok(/<span class="dsb-calendar__person"><a class="dsb-person__link" href="https:\/\/example.com\/doctor\/#shinjin">医師 新人テスト<\/a><\/span>/.test(front), 'site: linked name, no colour (the chosen category has none)');
  await p.goto(B + '/wp-admin/post.php?action=edit&post=' + staffId);
  await p.selectOption('select[name="dutysched_color_term"]', { label: '内科テスト' });
  await Promise.all([p.waitForNavigation(), p.click('#publish')]);
  front = await (await ctx.request.get(B + PAGE)).text();
  ok(front.includes('--dsb-person-color:#3b82f6') && front.includes('title="内科テスト"'), 'site: colour after choosing the coloured category');
  ok(/<li class="dsb-legend__item"[^>]*>内科テスト<\/li>/.test(front), 'site: legend lists the category');
  // Trash the person: gone from the site (the day keeps its entry, in case they come back).
  await p.goto(B + '/wp-admin/post.php?action=edit&post=' + staffId);
  await Promise.all([p.waitForNavigation(), p.click('#delete-action a')]);
  front = await (await ctx.request.get(B + PAGE)).text();
  ok(!front.includes('新人テスト'), 'site: a trashed person disappears');
  ok(errs.length === 0, 'no JS errors at the end: ' + errs.join(' | '));

  // ---------- Weekdays screen, a person's own hours, day colour, month note, print
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-week&cal=1');
  await p.waitForSelector('.wp-picker-container', { timeout: 60000 });
  await p.fill('input[name="week[2][am]"]', '8:30〜11:30');
  await p.fill('input[name="week[2][pm]"]', '14:30〜19:30');
  await p.evaluate(() => jQuery('input[name="week[4][color]"]').wpColorPicker('color', '#f6d5d5'));
  await Promise.all([p.waitForNavigation(), p.click('button[name="dutysched_week_save"]')]);
  ok(p.url().includes('week_saved') && await p.inputValue('input[name="week[2][pm]"]') === '14:30〜19:30', 'Weekdays: hours saved');
  ok(await p.inputValue('input[name="week[4][color]"]') === '#f6d5d5', 'Weekdays: colour saved');
  r = await post(ctx, '/wp-admin/admin.php?page=dutysched-week', { _wpnonce: 'bad', cal: '1', dutysched_week_save: '1' });
  ok(r.status === 403, 'Weekdays: bad nonce refused (' + r.status + ')');
  // Tampered forms: values in the wrong shape are ignored, never a crash.
  const wn = await nonceFrom(p, '.dsb-week form');
  r = await post(ctx, '/wp-admin/admin.php?page=dutysched-week', { _wpnonce: wn, cal: '1', dutysched_week_save: '1', 'week[1]': 'x', 'week[2][am][]': 'a', 'week[4][color][]': '#000000' });
  ok(r.status === 302, 'Weekdays: tampered form handled (' + r.status + ')');
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-week&cal=1');
  ok(await p.inputValue('input[name="week[2][pm]"]') === '14:30〜19:30' && await p.inputValue('input[name="week[4][color]"]') === '#f6d5d5', 'Weekdays: what was not sent properly is kept');
  // Closed every week: tick Sunday, see it closed on the calendar screen, then untick.
  await p.check('input[name="week[0][closed]"]');
  await Promise.all([p.waitForNavigation(), p.click('button[name="dutysched_week_save"]')]);
  ok(await p.isChecked('input[name="week[0][closed]"]') && await p.inputValue('input[name="week[2][pm]"]') === '14:30〜19:30', 'Weekdays: closed weekday saved, hours kept');
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-calendar&cal=1');
  const sundays = await p.locator('td.dsb-sun .dsb-day').count();
  const closedSundays = await p.locator('td.dsb-sun.is-closed-day .dsb-day').count();
  ok(sundays > 0 && sundays === closedSundays, 'Weekdays: every Sunday shows closed (' + closedSundays + '/' + sundays + ')');
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-week&cal=1');
  await p.uncheck('input[name="week[0][closed]"]');
  await Promise.all([p.waitForNavigation(), p.click('button[name="dutysched_week_save"]')]);
  ok(!await p.isChecked('input[name="week[0][closed]"]'), 'Weekdays: unticked closed weekday saved');

  // A person's own hours on Tuesday afternoon.
  const satoId = await (async () => { await p.goto(B + '/wp-admin/edit.php?post_type=dutysched_staff'); return p.getAttribute('#the-list tr:has-text("佐藤")', 'id').then(v => v.replace('post-', '')); })();
  await p.goto(B + '/wp-admin/post.php?action=edit&post=' + satoId);
  await p.click('.dsb-staff-hours summary');
  // One table per clinic; ticking a calendar shows only its table.
  ok(await p.isVisible('[data-dsb-cal="1"]') && await p.isVisible('[data-dsb-cal="2"]'), 'own hours: a table per calendar when the person is on all');
  await p.check('input[name="dutysched_calendars[]"][value="2"]');
  ok(!await p.isVisible('[data-dsb-cal="1"]') && await p.isVisible('[data-dsb-cal="2"]'), 'own hours: only the ticked calendar\'s table');
  await p.uncheck('input[name="dutysched_calendars[]"][value="2"]');
  await p.fill('input[name="dutysched_hours[1][2][pm]"]', '16:30〜19:30');
  await p.fill('input[name="dutysched_hours[2][2][pm]"]', '15:00〜17:30');
  await Promise.all([p.waitForNavigation(), p.click('#publish')]);
  ok(await p.inputValue('input[name="dutysched_hours[1][2][pm]"]') === '16:30〜19:30' && await p.inputValue('input[name="dutysched_hours[2][2][pm]"]') === '15:00〜17:30', 'own hours saved per calendar');

  // A day of its own colour, and a note under the month.
  const ym2 = nowYm;
  const tue = await p.evaluate((ym) => { const [y, m] = ym.split('-').map(Number); for (let d = 1; d <= 31; d++) { const dt = new Date(y, m - 1, d); if (dt.getMonth() !== m - 1) break; if (dt.getDay() === 2) return ym + '-' + String(d).padStart(2, '0'); } }, ym2);
  await p.goto(B + '/wp-admin/admin.php?page=dutysched-calendar&cal=1&ym=' + ym2);
  await p.click(`.dsb-day[data-date="${tue}"]`);
  await p.selectOption('.dsb-edit-color__mode', 'own');
  await p.fill('.dsb-edit-color__value', '#fde68a');
  await p.selectOption('.dsb-edit-slot[data-period="pm"] .dsb-edit-slot__add', satoId);
  await Promise.all([p.waitForNavigation(), p.click('#dsb-day-dialog button[type="submit"]')]);
  ok(await p.getAttribute(`td:has(.dsb-day[data-date="${tue}"])`, 'style') === '--dsb-cell-color:#fde68a', 'day colour saved and shown in the editor');
  await p.fill('#dsb-month-note', '年末年始は休診です。\n2行目');
  await Promise.all([p.waitForNavigation(), p.click('.dsb-month-note button')]);
  ok(p.url().includes('note_saved') && (await p.inputValue('#dsb-month-note')).includes('2行目'), 'month note saved');
  front = await (await ctx.request.get(B + PAGE)).text();
  const main = front.split('平塚院</h2>')[0];
  ok(main.includes('dsb-calendar__hours-label">午後：</span><span class="dsb-calendar__hours-time">14:30〜19:30<'), 'site: hours under the weekday');
  ok(main.includes('--dsb-cell-color:#fde68a') && main.includes('--dsb-cell-color:#f6d5d5'), 'site: day and weekday colours');
  ok(/佐藤 <span class="dsb-person__hours">16:30〜19:30<\/span>/.test(main), 'site: own hours under the name');
  ok(!main.includes('15:00〜17:30'), 'site: not the other clinic\'s own hours');
  ok(main.includes('年末年始は休診です。<br />') && !(front.split('平塚院</h2>')[1] || '').includes('年末年始'), 'site: note under this calendar only');

  // Print page: just the month, for editors only.
  const pr = await ctx.request.get(B + '/wp-admin/admin.php?page=dutysched-calendar&cal=1&ym=' + ym2 + '&dutysched_print=1');
  const prHtml = await pr.text();
  ok(pr.status() === 200 && prHtml.includes('dsb-print-title') && prHtml.includes('print.css') && !prHtml.includes('adminmenu'), 'print page: the month without the admin');
  ok(prHtml.includes('年末年始は休診です。') && prHtml.includes('dsb-calendar__hours'), 'print page: note and hours');
  {
    const actx = await b.newContext(); await login(actx, 'author1', 'pass');
    const ar = await actx.request.get(B + '/wp-admin/admin.php?page=dutysched-calendar&cal=1&dutysched_print=1');
    const at = await ar.text();
    ok(!at.includes('dsb-print-title'), 'print page: authors cannot open it');
    await actx.close();
  }
  {
    // Tampered forms on the calendar screen: handled, never a crash.
    await p.goto(B + '/wp-admin/admin.php?page=dutysched-calendar&cal=1&ym=' + ym2);
    const mn = await nonceFrom(p, '.dsb-month-note');
    const tr = await post(ctx, '/wp-admin/admin.php?page=dutysched-calendar', { _wpnonce: mn, dutysched_ym: ym2, cal: '1', dutysched_action: 'save_note', 'dutysched_note[]': 'x' });
    ok(tr.status === 302, 'month note: tampered form handled (' + tr.status + ')');
    const dr = await post(ctx, '/wp-admin/admin.php?page=dutysched-calendar', { _wpnonce: mn, dutysched_ym: ym2, cal: '1', dutysched_action: 'save_day', dutysched_date: tue, day_color_mode: 'own', 'day_color[]': '#000000' });
    ok(dr.status === 302, 'day colour: tampered form handled (' + dr.status + ')');
  }
  ok(errs.length === 0, 'no JS errors after the new screens: ' + errs.join(' | '));

  console.log(`http: ${pass}/${pass + fail.length} passed`);
  fail.forEach(f => console.log('  FAIL: ' + f));
  await b.close();
})();
