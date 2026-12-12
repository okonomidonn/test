/*
 * 登録・応募のメールアドレス欄で、確認メールが届きにくいアドレス（大学・携帯会社）を入れた人に、ひとこと出す（2026-12-12）。
 * 大学や携帯会社のアドレスは、外からのメールをはじいたり迷惑メールに入れたりすることが多く、確認が終わらない人が多かった。
 * 入力を止めはしない（そのアドレスでも登録できる）。ログインの欄（data-nohint）には出さない。
 */
(function () {
  var RE = /(\.ac\.jp|\.ed\.jp|\.edu)$|(^|\.)(docomo\.ne\.jp|ezweb\.ne\.jp|au\.com|biz\.au\.com|softbank\.ne\.jp|i\.softbank\.jp|[a-z]\.vodafone\.ne\.jp|ymobile\.ne\.jp|y-mobile\.ne\.jp|emobile\.ne\.jp|willcom\.com|uqmobile\.jp|rakumail\.jp|disney\.ne\.jp)$/i;
  var MSG = '大学や携帯会社のアドレスには、確認メールが届かないことがあります。Gmail や iCloud のアドレスがおすすめです（このまま登録もできます）。';
  function check(input) {
    var v = (input.value || '').trim();
    var at = v.lastIndexOf('@');
    var dom = at > 0 ? v.slice(at + 1) : '';
    var hint = input._zMailHint;
    var show = dom.indexOf('.') > 0 && RE.test(dom);
    if (show && !hint) {
      hint = document.createElement('p');
      hint.className = 'mail-hint';
      hint.setAttribute('role', 'status');
      hint.style.cssText = 'margin:6px 0 0;font-size:12.5px;line-height:1.6;color:#9A5B00;';
      hint.textContent = MSG;
      var box = input.closest('label') || input;
      box.parentNode.insertBefore(hint, box.nextSibling);
      input._zMailHint = hint;
    } else if (hint) {
      hint.hidden = !show;
    }
  }
  function bind() {
    var list = document.querySelectorAll('input[type="email"]:not([data-nohint]):not(#zmy-email)');
    for (var i = 0; i < list.length; i++) {
      (function (el) {
        if (el._zMailBound) return;
        el._zMailBound = true;
        el.addEventListener('blur', function () { check(el); });
        el.addEventListener('input', function () { if (el._zMailHint) check(el); });
      })(list[i]);
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bind); else bind();
})();
