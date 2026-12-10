import Link from "next/link";
import { HeroLeadForm } from "@/components/ai/hero-lead-form";
import { ApplyDialog, ApplyTrigger, FaqCards, SegmentTabs } from "@/components/ai/hotel-ui";
import { Head, Section, Stat } from "@/components/ai/lp";

// 旅館・ホテル専門のAIススメル（/ai/hotel）。見た目は求人サイト向けのトップ（jobs-landing）と同じきまりで作る。
// 数字は出典を確かめたものだけを載せ、宿泊に限らない数字はそう書く。やり方の細部や回数は書かない。

const FAQ: [string, string][] = [
  ["AI検索対策とは、何をすることですか？", "ChatGPTやGeminiに「○○で、家族で泊まれるおすすめの宿は？」と聞かれたとき、御社の宿が理由つきで紹介されるように整える取り組みです。GEO・LLMOとも呼ばれます。"],
  ["予約サイトに載っていれば、それで十分ではありませんか？", "予約サイトの情報もAIは参考にします。ただ、宿の考え方や細かな設備、周りでの過ごし方など、公式サイトにしかない情報が「選ぶ理由」になります。公式サイトと予約サイトで情報がずれていると、AIが古い情報を答えることもあるため、両方をそろえます。"],
  ["小さな宿でも、紹介されるようになりますか？", "「箱根のおすすめの旅館は？」のような広い質問では、有名な宿が強くなります。エリア・目的・客層をしぼった質問（例：子連れ、記念日、一人旅、ペット連れ）で選ばれることを目指します。条件が細かいほど、特色のある宿が選ばれやすくなります。"],
  ["口コミを増やせば、紹介されますか？", "口コミはAIも参考にする大切な情報です。ただし、決まった言葉を入れた口コミを集めるような方法は行いません。偽の口コミなど、ステルスマーケティングにあたることも一切行いません。公式サイトや地図の情報を正しく、くわしくすることから進めます。"],
  ["構造化データやllms.txtを入れれば、選ばれますか？", "それだけでは選ばれにくい、という調査結果があります。基本の設定は確かめますが、先に直すのは中身です。AIが答えに使える事実（料金・アクセス・設備・よくある質問など）が書かれているかを優先します。"],
  ["準備するものはありますか？", "無料診断は、宿の公式サイトのURLだけで始められます。資料の準備はいりません。"],
  ["どのAIを調べますか？", "ChatGPTとGeminiです。無料診断は、ChatGPTだけで質問の数を絞った簡易版です。"],
  ["ホームページの書き換えは、誰がしますか？", "書き直した原稿をお渡しします。反映は御社か、ホームページの制作会社にお願いしています。反映までお任せいただきたい場合は、ご相談ください。"],
  ["必ずAIに紹介されるようになりますか？", "AIでの表示や順位、予約数の保証はできません。AIの答えは毎回変わるため、同じ条件で測り直し、変化を数字でご報告します。"],
  ["効果が出るまで、どれくらいかかりますか？", "AIや検索に反映されるまで、数週間〜数か月かかります。整えたあとも、毎月測りながら進めることをおすすめしています。"],
  ["支払い方法は？", "銀行振込（請求書払い・前払い）です。詳しくは特定商取引法に基づく表記をご覧ください。"],
  ["誰が運営していますか？", "AIススメル（代表：鳥居潤）が運営しています。求人サイト向けのAI検索対策も行っていて、自社で運営する求人サイト「zaito」では、2026年10月8日〜11月4日の28日間に来た人の35.5%（1,390人中494人）がChatGPTからでした（GA4で集計。宿泊施設の実績ではありません）。"],
];

// 料金プラン（税別）。作業の範囲は、契約の条件の「範囲を超えるとき」とそろえる
const PLANS = [
  {
    name: "無料診断",
    term: "1回",
    price: "0",
    unit: "円",
    tax: "費用はかかりません",
    lead: "今、AIにどう見えているかを知る",
    items: ["ChatGPTで、宿の名前とエリア×目的の質問を聞く（簡易版）", "紹介されているか・情報が正しいかの結果", "最初に直す3つ", "3営業日以内にメールでお届け"],
  },
  {
    name: "整備プラン",
    term: "1回・30日間",
    price: "25",
    unit: "万円",
    tax: "税込275,000円",
    lead: "AIに選ばれる情報を、まとめて整える",
    items: ["ChatGPTとGeminiで詳しく診断し、競合の宿と比べる", "公式サイトの主なページ5つまでの書き直し原稿（トップの一文・客室・料金とプラン・アクセス・よくある質問など）", "Googleマップと予約サイト3つまでの、情報のずれの一覧と直し方", "30日後に同じ質問で測り直し、変化をご報告"],
    em: true,
  },
  {
    name: "月額ライト",
    term: "毎月・1か月単位",
    price: "3",
    unit: "万円／月",
    tax: "税込33,000円",
    lead: "整えた状態を、毎月測って守る",
    items: ["毎月、同じ質問でChatGPTとGeminiを測る", "紹介されたか・選ばれたか・どのページがもとになったかを月1回ご報告", "公式サイト・地図・予約サイトの情報のずれを点検", "AIの誤った説明が見つかったら、直し方をお伝え"],
  },
  {
    name: "月額スタンダード",
    term: "毎月・1か月単位",
    price: "5",
    unit: "万円／月",
    tax: "税込55,000円",
    lead: "外での紹介を増やし、選ばれる理由を強くする",
    items: ["月額ライトの内容すべて", "AIが参考にしている紹介記事・比較記事・観光サイトを調べ、運営元へ情報をお届け（文面は御社が確認してから送付）", "選ぶ理由を強くするページの書き直し原稿を毎月1つ"],
  },
];

const JSON_LD = {
  "@context": "https://schema.org",
  "@graph": [
    {
      "@type": "Organization",
      "@id": "https://www.aisusumeru.com/#org",
      name: "AIススメル",
      url: "https://www.aisusumeru.com/ai",
      logo: "https://www.aisusumeru.com/icon.png",
      email: "info@aisusumeru.com",
      founder: { "@type": "Person", name: "鳥居潤" },
    },
    {
      "@type": "Service",
      name: "AIススメル for ホテル（旅館・ホテルのAI検索対策）",
      serviceType: "AI検索対策（GEO・LLMO）",
      provider: { "@id": "https://www.aisusumeru.com/#org" },
      areaServed: "JP",
      audience: { "@type": "BusinessAudience", name: "旅館・ホテル・宿泊施設" },
      url: "https://www.aisusumeru.com/ai/hotel",
      description: "ChatGPT・Geminiで旅館・ホテルが理由つきで紹介されるよう、紹介のされ方を調べ、公式サイト・地図・予約サイト・紹介記事の情報を整えます。",
      offers: [
        { "@type": "Offer", name: "無料診断", price: 0, priceCurrency: "JPY" },
        { "@type": "Offer", name: "整備プラン（1回・税別）", price: 250000, priceCurrency: "JPY" },
        { "@type": "Offer", name: "月額ライト（月額・税別）", price: 30000, priceCurrency: "JPY" },
        { "@type": "Offer", name: "月額スタンダード（月額・税別）", price: 50000, priceCurrency: "JPY" },
      ],
    },
    {
      "@type": "FAQPage",
      mainEntity: FAQ.map(([q, a]) => ({ "@type": "Question", name: q, acceptedAnswer: { "@type": "Answer", text: a } })),
    },
  ],
};

// AIの答えのイメージ（架空の宿）。紹介される枠は数軒だけで、そこに入れるかを見せる
function AnswerMock() {
  return (
    <figure>
      <div className="rounded-lg bg-white p-5 text-slate-900 shadow-[0_24px_60px_rgba(0,0,0,0.35)] sm:p-6">
        <p className="ml-auto w-fit max-w-[90%] rounded-2xl rounded-br-sm bg-slate-100 px-4 py-3 text-sm leading-relaxed text-slate-800">
          箱根で、小学生の子ども連れでも気兼ねなく泊まれて、部屋に露天風呂がある旅館は？
        </p>
        <div className="mt-5 space-y-2 text-sm">
          <p className="text-slate-700">条件に合う宿を3つ紹介します。</p>
          {[
            { n: "A旅館", r: "全室に客室露天。子ども用の浴衣と食事を用意（公式サイトより）" },
            { n: "Bホテル", r: "和洋室で4人まで。駅から送迎あり（公式サイト・口コミより）" },
          ].map((x, i) => (
            <div key={x.n} className="rounded-md bg-[#F5F8FD] px-4 py-3">
              <p className="font-bold text-slate-900">{i + 1}. {x.n}</p>
              <p className="mt-0.5 text-slate-600">{x.r}</p>
            </div>
          ))}
          <div className="rounded-md border-2 border-dashed border-brand bg-[#F1F6FE] px-4 py-3">
            <p className="font-bold text-brand">3. 御社の宿は、ここに入っていますか？</p>
            <p className="mt-0.5 text-slate-600">理由が書かれていない宿は、紹介されにくくなります。</p>
          </div>
        </div>
      </div>
      <figcaption className="mt-3 text-center text-xs text-blue-100">AIの答えのイメージ（架空の宿）</figcaption>
    </figure>
  );
}

function ApplyButtons() {
  return (
    <div className="mt-9 flex flex-col gap-3 sm:flex-row">
      <ApplyTrigger className="group inline-flex min-h-14 items-center justify-center gap-3 rounded-md bg-white px-8 text-lg font-bold text-brand shadow-[0_8px_24px_rgba(0,0,0,0.18)] transition hover:-translate-y-0.5 hover:bg-blue-50">無料で診断する<span aria-hidden className="transition group-hover:translate-x-1">→</span></ApplyTrigger>
      <Link href="/ai/hotel#check" className="inline-flex min-h-14 items-center justify-center rounded-md border border-white/60 px-8 font-bold text-white transition hover:bg-white/10">診断でわかること</Link>
    </div>
  );
}

export function HotelLanding() {
  return (
    <div className="-mb-8 -mt-8">
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(JSON_LD) }} />

      {/* ファーストビュー */}
      <section className="relative ml-[calc(50%-50vw)] w-screen overflow-hidden bg-brand text-white">
        <div className="relative mx-auto grid max-w-6xl items-center gap-12 px-4 pb-16 pt-14 sm:px-6 sm:pb-20 sm:pt-20 lg:grid-cols-[1.05fr_1fr]">
          <div>
            <p className="palt text-sm font-bold text-blue-200">旅館・ホテル専門のAI検索対策</p>
            <h1 className="mt-4 text-[2.125rem] font-black leading-[1.2] min-[400px]:text-[2.5rem] sm:text-[3.5rem] xl:text-[3.875rem]">
              宿も、
              <br />
              <span className="whitespace-nowrap">AIで選ばれる時代へ。</span>
            </h1>
            <p className="palt mt-6 text-lg font-bold leading-relaxed text-blue-50 sm:text-xl">ChatGPTに、理由つきで紹介される宿へ。</p>
            <p className="mt-4 max-w-xl text-sm leading-relaxed text-blue-100 sm:text-base">AIススメル for ホテルは、旅館・ホテルの公式サイト・Googleマップ・予約サイト・紹介記事の情報を整え、ChatGPTやGeminiで「エリア×目的」の質問に御社の宿が紹介されるようにするサービスです。</p>
            <ApplyButtons />
            <p className="mt-5 text-sm text-blue-100">入力は1分　｜　公式サイトのURLだけ　｜　3営業日以内にお届け</p>
          </div>
          <AnswerMock />
        </div>
      </section>

      {/* 旅行者のAI利用：出典を確かめた数字だけ */}
      <Section id="why">
        <Head title={<>宿探しも、<br />検索からAIへ。</>} desc="AIに旅行の計画を相談する人が増えています。ただ、AIが宿の名前を挙げても、情報が足りない宿は選ばれていません。" />
        <div className="mt-10 grid gap-3 lg:grid-cols-2">
          <div className="rounded-md bg-[#F1F6FE] p-7 sm:p-9">
            <p className="palt font-bold text-slate-800">生成AIで旅行の計画を立てた人のうち、AIがすすめた場所に実際に行った人</p>
            <div className="mt-4"><Stat pre="約" value="55" unit="%" /></div>
            <p className="mt-3 text-sm text-slate-600">行かなくても検討した人は、さらに約30%。</p>
          </div>
          <div className="rounded-md bg-[#F1F6FE] p-7 sm:p-9">
            <p className="palt font-bold text-slate-800">AIに宿の候補を出してもらった338人のうち、その宿を選ばなかった人</p>
            <div className="mt-4"><Stat value="226" unit="人" /></div>
            <p className="mt-3 text-sm text-slate-600">理由は「口コミがよくない」「レビューが少ない」「情報が足りない」「写真が足りない」など。</p>
          </div>
        </div>
        <p className="mt-4 text-xs leading-relaxed text-slate-500">
          出典：宿研「生成AIを使った旅行計画の実態調査」（直近で生成AIを使って旅行計画を立てた全国630人。Forbes JAPAN 2026年2月25日の記事より）。
          なお、日本でAIが買い物の判断に関わった消費は、2026年時点で12.5兆円（調査した14カテゴリーの消費の18%）と推計されています（BCG、2026年11月発表。宿泊はこの14カテゴリーに含まれません）。
        </p>
      </Section>

      {/* 紹介される枠は少ない */}
      <Section tone="navy">
        <Head light title={<>AIの答えに挙がる宿は、<br />数軒だけ。</>} desc="検索結果は何ページも続きますが、AIの答えで名前が出るのは数軒です。広い質問では有名な宿が強いため、エリア・目的・客層をしぼった質問で、理由つきで選ばれることを目指します。" />
        <ul className="mt-10 grid gap-3 md:grid-cols-3">
          {[
            ["エリア × 子連れ", "箱根で、小学生の子どもと気兼ねなく泊まれる旅館は？"],
            ["エリア × 記念日", "金沢で、結婚記念日に部屋で夕食を食べられる宿は？"],
            ["エリア × 一人旅", "京都駅から歩けて、一人でも泊まりやすい静かな宿は？"],
          ].map(([k, q]) => (
            <li key={k} className="rounded-md bg-white p-6 text-slate-900">
              <p className="text-sm font-bold text-brand">{k}</p>
              <p className="palt mt-2 font-bold leading-relaxed">「{q}」</p>
            </li>
          ))}
        </ul>
        <p className="mt-6 text-xs text-blue-100">質問の例です。御社の宿の強みに合わせて、質問を決めます。</p>
      </Section>

      {/* 診断の内容 */}
      <Section id="check">
        <Head title={<>御社の宿が、<br />AIにどう見えているか。</>} desc="宿の名前・エリア・目的別の質問をAIに何度も聞き、全部の答えを読んで、4つの点から確かめます。" />
        <div className="mt-10 grid gap-3 sm:grid-cols-2">
          {[
            { t: "名前が出てくるか", b: "条件に合う質問で、御社の宿が挙がるか。競合の宿だけが出ていないか。" },
            { t: "正しく伝わっているか", b: "料金・アクセス・設備などに、誤りや古い情報がないか。" },
            { t: "選ぶ理由が伝わっているか", b: "ほかの宿と比べたとき、御社の強みが理由として書かれているか。" },
            { t: "根拠になるページがあるか", b: "AIが答えのもとにできる公式の情報があるか。もとにしているページが競合に偏っていないか。" },
          ].map((c) => (
            <div key={c.t} className="rounded-md bg-[#F1F6FE] p-7">
              <p className="palt text-xl font-bold text-slate-900">{c.t}</p>
              <p className="mt-2 text-slate-600">{c.b}</p>
            </div>
          ))}
        </div>
        <p className="mt-3 text-xs text-slate-500">無料診断は、ChatGPTだけで質問の数を絞った簡易版です。結果と、最初に直す3つをお届けします。</p>
      </Section>

      {/* 整えること */}
      <Section id="fix" tone="soft">
        <Head title={<>AIが紹介したくなる情報を、<br />そろえる。</>} desc="記事をたくさん増やすのではなく、今ある公式サイトと、外での紹介のされ方を整えます。" />
        <div className="mt-10">
          <SegmentTabs
            tabs={[
          {
            label: "一文で伝える",
            panel: (
          <div className="grid min-h-[20rem] items-center gap-8 rounded-lg bg-white p-7 ring-1 ring-slate-200 sm:p-10 lg:grid-cols-[1fr_1.1fr]">
            <div>
              <p className="palt text-2xl font-bold text-slate-900">どんな宿か、一文で伝わるように</p>
              <p className="mt-3 leading-relaxed text-slate-700">AIは、質問の条件に合う宿を選んで紹介します。場所・特徴・向いているお客さまがはっきり書かれていないと、どの質問にも選ばれません。</p>
            </div>
            <div className="space-y-2">
              <div className="rounded-md bg-[#F5F6F8] p-5">
                <p className="text-xs font-bold text-slate-500">よくある説明</p>
                <p className="palt mt-1 font-bold text-slate-500">心やすらぐ、癒やしのひとときを。</p>
                <p className="mt-2 text-sm text-slate-600">どこにある、どんな人向けの宿かが分からない。AIが紹介する理由がない。</p>
              </div>
              <div className="rounded-md border-2 border-brand bg-[#F1F6FE] p-5">
                <p className="text-xs font-bold text-brand">伝わる説明</p>
                <p className="palt mt-1 font-bold text-slate-900">箱根湯本駅から車で10分。全12室すべてに源泉かけ流しの露天風呂が付いた、家族で泊まりやすい旅館。</p>
                <ul className="mt-3 flex flex-wrap gap-1.5 text-xs font-bold">
                  {[["場所", "箱根湯本"], ["特徴", "客室露天"], ["お客さま", "家族"], ["規模", "全12室"]].map(([k, v]) => (
                    <li key={k} className="rounded-sm bg-white px-2 py-1 text-slate-700"><span className="text-brand">{k}</span>：{v}</li>
                  ))}
                </ul>
              </div>
              <p className="text-xs text-slate-500">架空の宿の例です。</p>
            </div>
          </div>
            ),
          },
          {
            label: "数字を文章で",
            panel: (
          <div className="grid min-h-[20rem] items-center gap-8 rounded-lg bg-white p-7 ring-1 ring-slate-200 sm:p-10 lg:grid-cols-[1fr_1.1fr]">
            <div>
              <p className="palt text-2xl font-bold text-slate-900">数字と事実を、文章で書く</p>
              <p className="mt-3 leading-relaxed text-slate-700">写真や画像の中の文字は、AIが読み取れないことがあります。客室の広さや定員、温泉、アクセス、食事、子どもやペットの受け入れを、ページの文章で書きます。</p>
            </div>
            <dl className="divide-y divide-slate-200 rounded-md bg-[#F5F8FD] px-5 text-sm">
              {[
                ["客室", "和室10畳＋広縁、定員4名、露天風呂付き"],
                ["温泉", "単純温泉、源泉かけ流し"],
                ["アクセス", "箱根湯本駅から車で10分、送迎あり（要予約）"],
                ["食事", "夕食は個室の食事処、子ども向けの献立あり"],
                ["駐車場", "12台・無料"],
              ].map(([k, v]) => (
                <div key={k} className="grid grid-cols-[5rem_1fr] gap-3 py-3">
                  <dt className="font-bold text-slate-500">{k}</dt>
                  <dd className="text-slate-800">{v}</dd>
                </div>
              ))}
            </dl>
          </div>
            ),
          },
          {
            label: "地図・予約サイト",
            panel: (
          <div className="grid min-h-[20rem] items-center gap-8 rounded-lg bg-white p-7 ring-1 ring-slate-200 sm:p-10 lg:grid-cols-[1fr_1.1fr]">
            <div>
              <p className="palt text-2xl font-bold text-slate-900">地図・予約サイトの情報もそろえる</p>
              <p className="mt-3 leading-relaxed text-slate-700">AIは、Googleマップのプロフィールや予約サイトの情報も答えのもとにします。公式サイトとずれていたり、古いままだったりする所を見つけて直します。</p>
            </div>
            <ul className="space-y-2 rounded-md bg-[#F5F8FD] p-5 text-sm">
              {[["Googleマップ", "駐車場：情報なし → 12台・無料"], ["予約サイト", "チェックイン：14時（古い）→ 15時"], ["公式サイト", "よくある質問：なし → 追加"]].map(([t, v]) => (
                <li key={t} className="flex items-center justify-between gap-3 rounded-md bg-white px-4 py-3"><span className="font-medium text-slate-800">{t}</span><span className="text-right text-xs font-bold text-brand">{v}</span></li>
              ))}
            </ul>
          </div>
            ),
          },
          {
            label: "紹介記事",
            panel: (
          <div className="grid min-h-[20rem] items-center gap-8 rounded-lg bg-white p-7 ring-1 ring-slate-200 sm:p-10 lg:grid-cols-[1fr_1.1fr]">
            <div>
              <p className="palt text-2xl font-bold text-slate-900">紹介記事に、正しく載るように</p>
              <p className="mt-3 leading-relaxed text-slate-700">AIは、宿の比較記事やまとめ記事も読んで答えをつくります。そこに御社の宿が正しく載るよう、運営元への情報提供を進めます。掲載するかどうかは各媒体の判断です。</p>
            </div>
            <div className="rounded-md bg-[#F5F8FD] p-5">
              <p className="text-xs font-bold text-slate-500">AIが答えのもとにしたページ（イメージ）</p>
              <ul className="mt-3 space-y-2 text-sm">
                {[["子連れで泊まれる箱根の宿まとめ", "掲載なし → 掲載"], ["客室露天のある旅館の比較", "情報が古い → 更新"], ["地域の観光協会の宿一覧", "説明なし → 追加"]].map(([t, v]) => (
                  <li key={t} className="flex items-center justify-between gap-3 rounded-md bg-white px-4 py-3"><span className="font-medium text-slate-800">{t}</span><span className="shrink-0 text-xs font-bold text-brand">{v}</span></li>
                ))}
              </ul>
            </div>
          </div>
            ),
          },
            ]}
          />
        </div>
        <p className="mt-4 text-xs leading-relaxed text-slate-500">偽の口コミや、広告と分からない宣伝（ステルスマーケティング）は一切行いません。御社の名前で外に出るものは、すべて事前にご確認いただきます。</p>
      </Section>

      {/* 料金 */}
      <Section id="pricing">
        <Head title="まずは無料診断から。" desc="整えるご依頼は、結果を見てから決めてください。" />
        <div className="mt-10 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          {PLANS.map((p) => (
            <div key={p.name} className={`flex flex-col rounded-md p-6 ${p.em ? "bg-brand text-white" : "bg-[#F1F6FE] text-slate-900"}`}>
              <p className="palt text-lg font-bold">{p.name}</p>
              <p className={`mt-1 text-xs font-bold ${p.em ? "text-blue-100" : "text-slate-500"}`}>{p.term}</p>
              <div className="mt-4"><Stat value={p.price} unit={p.unit} className={p.em ? "text-white" : "text-slate-900"} /></div>
              <p className={`mt-1 text-xs ${p.em ? "text-blue-100" : "text-slate-500"}`}>{p.tax}</p>
              <p className={`palt mt-4 text-sm font-bold leading-relaxed ${p.em ? "text-white" : "text-slate-800"}`}>{p.lead}</p>
              <ul className={`mt-3 flex-1 space-y-2 text-sm leading-relaxed ${p.em ? "text-blue-50" : "text-slate-600"}`}>
                {p.items.map((t) => (
                  <li key={t} className="flex gap-2"><span aria-hidden className={p.em ? "text-white" : "text-brand"}>✓</span><span>{t}</span></li>
                ))}
              </ul>
              <ApplyTrigger className={`group mt-6 inline-flex items-center justify-between border-t pt-4 text-sm font-bold ${p.em ? "border-white/30" : "border-slate-300"}`}>まずは無料診断から<span aria-hidden className="transition group-hover:translate-x-1">→</span></ApplyTrigger>
            </div>
          ))}
        </div>
        <p className="mt-3 text-sm text-slate-600">月額プランは、整備プランで情報を整えたあとに始めるのがおすすめです。整えずに測り続けても、変化が出にくいためです。</p>
        <div className="mt-8 grid gap-3 lg:grid-cols-2">
          <div className="rounded-lg p-6 ring-1 ring-slate-200">
            <p className="font-bold text-slate-900">料金の内訳</p>
            <dl className="mt-3 divide-y divide-slate-200 text-sm">
              {[
                ["初期費用", "なし"],
                ["整備プラン", "250,000円（税込275,000円）・1回のみ"],
                ["月額ライト", "30,000円／月（税込33,000円）"],
                ["月額スタンダード", "50,000円／月（税込55,000円）"],
                ["料金に含まないもの", "ホームページへの反映作業、写真の撮影、広告費、予約サイトの掲載料"],
              ].map(([k, v]) => (
                <div key={k} className="grid gap-1 py-3 sm:grid-cols-[8rem_1fr] sm:gap-4">
                  <dt className="font-bold text-slate-500">{k}</dt>
                  <dd className="text-slate-800">{v}</dd>
                </div>
              ))}
            </dl>
          </div>
          <div className="rounded-lg p-6 ring-1 ring-slate-200">
            <p className="font-bold text-slate-900">契約の条件</p>
            <dl className="mt-3 divide-y divide-slate-200 text-sm">
              {[
                ["整備プラン", "1回きりの契約です。自動で更新されることはありません。"],
                ["月額プラン", "ライト・スタンダードとも1か月単位で、最低契約期間はありません。当月20日までにご連絡いただくと、当月末で終了します。プランの変更は翌月から。"],
                ["範囲を超えるとき", "客室が50室を超える宿や、書き直すページが6ページ以上になるときは、先にお見積もりをお出しします。合意なしに費用が発生することはありません。"],
                ["お支払い", "銀行振込（請求書払い・前払い）"],
              ].map(([k, v]) => (
                <div key={k} className="grid gap-1 py-3 sm:grid-cols-[8rem_1fr] sm:gap-4">
                  <dt className="font-bold text-slate-500">{k}</dt>
                  <dd className="text-slate-800">{v}</dd>
                </div>
              ))}
            </dl>
          </div>
        </div>
        <p className="mt-3 text-xs leading-relaxed text-slate-500">価格は税別です。AIでの表示・順位や予約数を保証するものではありません。</p>
      </Section>

      {/* お申し込みの流れ */}
      <Section tone="soft">
        <Head title="お申し込みの流れ" desc="無料診断から、整えるご依頼まで。どこで止めても費用はかかりません。" />
        <ol className="mt-10 grid gap-3 lg:grid-cols-3">
          {[
            { t: "フォームに入力", b: "宿の名前・公式サイトのURL・お名前・メールアドレスだけ。1分で終わります。", tag: "1分" },
            { t: "診断結果をお届け", b: "AIでの紹介のされ方と、最初に直す3つを、メールでお送りします。", tag: "3営業日以内" },
            { t: "ご希望ならご相談", b: "結果をもとに、進め方とお見積もりをご案内します。", tag: "無料" },
          ].map((x) => (
            <li key={x.t} className="rounded-md bg-white p-7">
              <span className="palt inline-block rounded-sm bg-[#F1F6FE] px-2 py-0.5 text-xs font-bold text-brand">{x.tag}</span>
              <p className="palt mt-3 text-xl font-bold text-slate-900">{x.t}</p>
              <p className="mt-2 leading-relaxed text-slate-700">{x.b}</p>
            </li>
          ))}
        </ol>
      </Section>

      {/* よくある質問 */}
      <Section id="faq">
        <div className="grid gap-10 lg:grid-cols-[0.6fr_1.4fr]">
          <Head title="よくある質問" />
          <FaqCards items={FAQ} />
        </div>
      </Section>

      {/* 申し込み */}
      <Section id="apply" tone="navy">
        <Head light center title="3営業日以内に、診断結果をお送りします。" desc="宿の公式サイトのURLを送るだけ。資料の準備も、費用もいりません。" />
        <div className="mx-auto mt-10 max-w-xl rounded-md bg-white p-6 text-slate-900 shadow-[0_24px_60px_rgba(0,0,0,0.25)] sm:p-8">
          <HeroLeadForm idPrefix="apply" plan="hotel" companyLabel="宿の名前（会社名）" companyPlaceholder="例）ススメル旅館" urlLabel="宿の公式サイトのURL" urlPlaceholder="例）https://example-ryokan.jp" />
        </div>
      </Section>
      <ApplyDialog />
    </div>
  );
}
