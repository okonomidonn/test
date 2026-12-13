#!/usr/bin/env python3
"""
営業先リストの「送信OK」の会社から、送るためのファイルを作る（2026-12-10）。
- メールの会社 → sales/mail/{日付}_HERP_メール.json（.github/workflows/send-sales-mail.yml で info@ から送る）
- フォームの会社 → sales/forms/{日付}_HERP.json（自動送信）と sales/ClaudeInChrome用_送信の指示_{日付}_HERP.md（自動で送れなかった会社を PC の Claude in Chrome で送る）
文面は sales/営業文_2026-12_v5_成果報酬3万円.md の B'（まだ zaito に載せていない会社向け）。 12/12 から金額は1名5万円（運営者の判断）。
使い方：python3 make_send_files.py rows.json 2026-12-10
rows.json は prod-leads-import.yml の approve_export が出す LEAD 行を JSON の配列にしたもの。
"""
import json, re, sys

rows = [r for r in json.load(open(sys.argv[1], encoding='utf-8')) if r['status'] == 'approved']
date = sys.argv[2]


def subject(r):
    # 相手の求人名を入れた件名（12/12 運営者「求人名を入れる件名で」）
    t = re.sub(r'【[^】]*】|\[[^\]]*\]', '', r.get('job_title') or '')  # 【〇〇】や「｜本社勤務」などの付け足しを外す
    parts = [p.strip(' /／・') for p in re.split(r'[｜|]', t) if p.strip(' /／・')]
    parts = [p for p in parts if p not in ('正社員', '業務委託', 'アルバイト', 'インターン', '契約社員')] or parts  # 雇用形態だけの部分は求人名にしない
    t = re.sub(r'[\s　]+', ' ', parts[0] if parts else '').strip(' /／・')
    if not t or '面談' in t:  # 「カジュアル面談」などは求人名にしない
        return '在宅の募集について（大学生の在宅求人サイト zaito）'
    if len(t) > 30:
        t = t[:30] + '…'
    return '「' + t + '」の募集について（大学生の在宅求人サイト zaito）'


def body(r, by_mail):
    title = r['job_title'].strip() or '在宅の求人'
    if len(title) > 60:
        title = title[:60] + '…'
    listed = '掲載中' in r.get('note', '')
    intro = ('御社の募集を拝見し、ご連絡を差し上げました。\n' if '面談' in title else
             '御社の「' + title + '」の募集を拝見し、ご連絡を差し上げました。\n')
    # 業務委託の募集には「勤務・退職」ではなく「業務・契約」の言葉を使う（12/13）
    itaku = '業務委託' in (r.get('job_title', '') + r.get('note', ''))
    start, quit = ('業務を開始', 'ご自身の都合で契約を終えられた') if itaku else ('勤務を開始', 'ご自身の都合で退職された')
    if listed:
        intro += '現在、御社の募集をzaitoで紹介しております（応募は御社の募集ページへご案内しております）。\n'
    ask = ('ご興味をお持ちいただけましたら、本メールにご返信いただけますと幸いです。原稿の案をお送りいたします。\n'
           if by_mail else
           'ご興味をお持ちいただけましたら、info@zaito-work.com までご連絡いただけますと幸いです。原稿の案をお送りいたします。\n')
    text = (r['company'] + '\n採用ご担当者様\n\n'
            '突然のご連絡にて失礼いたします。\n'
            '大学生向けの在宅求人サイト「zaito」を運営しております、〇〇と申します。\n\n'
            + intro +
            'zaitoは、研修も含めて完全在宅で働ける求人に絞った、大学生向けの求人サイトです。在宅で長く続けられる仕事を探している大学生に、全国からご利用いただいております。\n\n'
            'zaitoの特長は、応募と同時に「録画面接」を行える点です。学生は応募したその場で、御社が設定した質問に動画で回答します。御社には、応募の内容と回答の動画がそろった状態で届きますので、書類だけでは分からない話し方や人柄を、すぐにご確認いただけます。\n'
            '録画面接は最初の選考として行うもので、その後の面接は、これまでどおり御社の進め方で行っていただけます。回答をご覧になって、お話ししてみたいと思った方とだけ面接を設定できますので、日程調整の手間が減り、採用までをスピーディーに進めていただけます。\n\n'
            'つきましては、この募集を' + ('zaitoで直接' if listed else 'zaitoに') + '掲載していただけないでしょうか。\n'
            '求人の原稿は、御社の募集ページをもとに弊社で作成いたしますので、御社には内容をご確認いただくだけで結構です。\n\n'
            '掲載は無料で、費用は、採用された方が実際に' + start + 'された時点で、1名あたり5万円のみ頂戴しております。万一、' + start[:2] + '開始から2週間以内に、採用された方が' + quit + '場合は、全額を返金いたします。なお、現在は先着10社様に限り、最初に採用された1名分の費用はいただいておりません。\n\n'
            + ask +
            'ご多忙のところ恐縮ですが、ご検討のほど、何卒よろしくお願い申し上げます。\n\n'
            'zaito 運営　〇〇\ninfo@zaito-work.com\nhttps://zaito-work.com/\n')
    if by_mail:
        text += '\n本メールは、御社ウェブサイトに掲載のアドレス宛にお送りしております。今後のご案内が不要の場合は、お手数ですがその旨をご返信ください。\n'
    return text


mail = [r for r in rows if '@' in r['contact'] and '/' not in r['contact']]
form = [r for r in rows if r not in mail]

json.dump([{'company': r['company'], 'to': r['contact'], 'subject': subject(r), 'body': body(r, True)} for r in mail],
          open(f'sales/mail/{date}_HERP_メール.json', 'w', encoding='utf-8'), ensure_ascii=False, indent=1)

out = []
out.append(f'# Claude in Chrome に渡す指示（{date}・HERPのフルリモート求人から集めた会社への掲載の提案・{len(form)}社）\n')
out.append('営業先リスト（管理画面「求人 > 営業先リスト」）で運営者が「送信OK」にした会社のうち、連絡先が問い合わせフォームの会社。')
out.append('文面は sales/営業文_2026-12_v5_成果報酬3万円.md の B\'。sales/leads/make_send_files.py で会社ごとに作った。')
out.append('貼る前に、「---ここから---」のすぐ下の「名前：＿＿＿」に運営者の名前を書き入れる（リポジトリに名前を残さないため空けてある）。\n')
out.append('---ここから---')
out.append('名前：＿＿＿（本文の「〇〇」は、この名前に変えてください）')
out.append('フリガナ：＿＿＿\n')
out.append(f'zaito（大学生向けの完全在宅の求人サイト）の営業として、下の{len(form)}社の問い合わせフォームに、会社ごとの本文を送ってください。\n')
out.append('## 共通の進め方（1社ずつ）')
out.append('1. 送り先のページを新しいタブで開く。フォームが見つからない・合う窓口がない場合は、送らずに次へ進み、最後に報告する。')
out.append('2. 「営業・セールスのご連絡はお断り」「人材紹介・求人広告の営業はお断り」などの注意書きがあれば、送らずに次へ進み、最後に報告する。')
out.append('3. フォームを埋める。会社名：zaito（大学生の在宅求人サイト） ／ お名前：上の名前 ／ フリガナ：上のフリガナ ／ メールアドレス：info@zaito-work.com ／ 部署：運営 ／ 役職：代表 ／ 種別：「その他」、なければ「ご提案」「採用」「事業提携」に近いもの ／ 件名の欄があれば、その会社の件名 ／ 本文の欄に、その会社の本文（「〇〇」は名前に変える）。')
out.append('4. 電話番号など、上にない必須の欄があれば、私に聞く（一度教えた電話番号は、ほかの会社にも使ってよい）。本文の文字数に上限があれば、内容を変えずに短くして、送る前に見せる。')
out.append('5. 最初の3社は、送信ボタンを押す前に入力した内容を見せて、私の「OK」を待つ。4社目からは、同じ形で入力できていれば、そのまま送ってよい（迷う欄があれば聞く）。')
out.append('6. 送ったら、送信完了の画面が出たかを確かめる。reCAPTCHA などで止まったら、無理に進めず次へ進み、最後に報告する。')
out.append('7. 全部終わったら、会社ごとに「送った／送らなかった（理由）／止まった」を一覧で報告し、sales/営業状況_引き継ぎ.md の最後に表で追記して、コミットしてプッシュする（電話番号は書かない）。\n')
for i, r in enumerate(form, 1):
    out.append(f'### {i}. {r["company"]}')
    out.append(f'送り先：{r["contact"]}')
    out.append(f'見つけた求人：{r["source_url"]}')
    out.append('件名：' + subject(r))
    out.append('本文：\n```\n' + body(r, False) + '```\n')
out.append('---ここまで---')
open(f'sales/ClaudeInChrome用_送信の指示_{date}_HERP{len(form)}社.md', 'w', encoding='utf-8').write('\n'.join(out) + '\n')

# フォームの自動送信（scripts/form_sender/send_forms.js・.github/workflows/send-forms.yml）用の一覧。
import os
os.makedirs('sales/forms', exist_ok=True)
json.dump([{'id': r['id'], 'company': r['company'], 'url': r['contact'], 'subject': subject(r), 'body': body(r, False)} for r in form],
          open(f'sales/forms/{date}_HERP.json', 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
print('メール', len(mail), 'フォーム', len(form))
