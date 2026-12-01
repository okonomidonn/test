const pptxgen = require('pptxgenjs');
const pres = new pptxgen();
pres.layout = 'LAYOUT_16x9';
pres.title = 'zaitoのご紹介と広報のご相談';
const NAVY='0B1530', BLUE='3D5AFE', G1='3A4563', G2='4A5573', G3='6B7590', LINE='E6E9F0';
// 相手のPCにない書体だと、別の書体に置き換わって崩れる。WindowsとMacの両方に入っている游ゴシックと、数字はArialにする。
const JP='Yu Gothic', EN='Arial';
const T=(s,text,o)=>s.addText(text,Object.assign({isTextBox:true,margin:0,fontFace:JP,valign:'top'},o));
const line=(s,x,y,w,color,width)=>s.addShape(pres.shapes.LINE,{x,y,w,h:0,line:{color:color||LINE,width:width||0.75}});
const logo=(s,x,y,size)=>s.addText([{text:'za',options:{color:NAVY}},{text:'i',options:{color:BLUE}},{text:'to',options:{color:NAVY}}],{isTextBox:true,x,y,w:3,h:size/50,fontFace:EN,fontSize:size,bold:true,margin:0});
let page=1;
function content(label,title){
  const s=pres.addSlide(); s.background={color:'FFFFFF'}; page++;
  T(s,label,{x:0.7,y:0.55,w:8.6,h:0.3,fontSize:11,bold:true,color:BLUE,fontFace:JP});
  T(s,title,{x:0.7,y:0.85,w:8.6,h:0.6,fontSize:24,bold:true,color:NAVY});
  T(s,'zaito　'+page,{x:0.7,y:5.2,w:2,h:0.25,fontSize:9,color:G3,fontFace:JP});
  return s;
}
function rows(s,items,y0,rh,labelW){
  items.forEach(([k,v],i)=>{const y=y0+i*rh; line(s,0.7,y,8.6);
    T(s,k,{x:0.7,y:y+0.14,w:labelW||2.6,h:rh-0.2,fontSize:14,bold:true,color:NAVY});
    T(s,v,{x:0.7+(labelW||2.6)+0.2,y:y+0.14,w:8.6-(labelW||2.6)-0.2,h:rh-0.2,fontSize:13,color:G1});});
  line(s,0.7,y0+items.length*rh,8.6);
}

// 1 表紙
{const s=pres.addSlide(); s.background={color:'FFFFFF'};
 logo(s,0.7,0.6,30);
 T(s,'九大生に、出社しないで働ける\n仕事を届けたい',{x:0.7,y:1.75,w:8.6,h:1.4,fontSize:34,bold:true,color:NAVY,lineSpacingMultiple:1.1});
 T(s,'完全在宅の求人サイト「zaito」のご紹介と、広報のご相談',{x:0.7,y:3.3,w:8.6,h:0.4,fontSize:15,color:G1});
 T(s,'zaito 運営｜2026年11月30日',{x:0.7,y:4.75,w:8.6,h:0.3,fontSize:11,color:G2});}

// 2 本日の流れ
{const s=content('AGENDA','本日の流れ');
 const it=['zaitoとは','立ち上げた理由と、いまの数字','九大生にとってのメリット','お願いしたい広報の形','お聞きしたいこと・次の進め方'];
 it.forEach((t,i)=>{const y=1.65+i*0.68; line(s,0.7,y,8.6);
  T(s,String(i+1).padStart(2,'0'),{x:0.7,y:y+0.16,w:0.8,h:0.4,fontSize:18,bold:true,color:BLUE,fontFace:EN});
  T(s,t,{x:1.6,y:y+0.17,w:7.5,h:0.4,fontSize:16,bold:true,color:NAVY});});
 line(s,0.7,1.65+5*0.68,8.6);}

// 3 zaitoとは
{const s=content('01　zaitoとは','すべて自宅で完結する求人だけを集めています');
 rows(s,[
  ['載せている求人','完全在宅（フルリモート）で、大学生が応募できる\nアルバイト・長期インターンだけ。面接もオンラインで\n受けられるものを選んでいます。'],
  ['仕事の例','事務・アシスタント、カスタマーサポート、SNS運用、動画編集、\nオンライン講師、エンジニアなど'],
  ['使い方','学生の利用は無料です。求人を見て、気になる求人から\n応募ページへ進みます（応募は各社のページで行います）。'],
 ],1.75,1.05);}

// 4 理由と数字
{const s=content('02　立ち上げた理由と、いまの数字','住んでいる場所で、働ける仕事が決まらないように');
 T(s,'条件の良いアルバイトや長期インターンは、首都圏に集まっています。\n地方に住んでいても首都圏の会社で働けるように、地方の大学生と\n首都圏の大学生の就業格差をなくしたいと考えて始めました。',{x:0.7,y:1.6,w:8.6,h:1.0,fontSize:13,color:G1,lineSpacingMultiple:1.15});
 const st=[[['約','1,800','人'],'月にzaitoを使っている人の数',BLUE],[['','260','人以上'],'メールアドレスで登録した人の数',NAVY],[['約','80','件'],'いま載せている完全在宅の求人',NAVY]];
 st.forEach(([n,d,c],i)=>{const x=0.7+i*2.95; line(s,x,2.95,2.7);
  s.addText([{text:n[0],options:{fontFace:JP,fontSize:22,color:c,bold:true}},{text:n[1],options:{fontFace:EN,fontSize:44,color:c,bold:true}},{text:n[2],options:{fontFace:JP,fontSize:22,color:c,bold:true}}].filter(r=>r.text),{isTextBox:true,x,y:3.1,w:2.7,h:0.8,bold:true,color:c,margin:0,valign:'bottom'});
  T(s,d,{x,y:4.05,w:2.7,h:0.5,fontSize:12,color:G2});});
 T(s,'2026年11月時点',{x:0.7,y:4.75,w:8.6,h:0.25,fontSize:10,color:G3});}

// 5 九大生のメリット
{const s=content('03　九大生にとってのメリット','福岡にいながら、東京の会社の仕事に挑戦できます');
 rows(s,[
  ['通勤がいらない','伊都キャンパスや自宅から、移動の時間をかけずに働けます。'],
  ['授業と両立しやすい','週2日から、週5時間からなど、\n短い時間で始められる求人があります。'],
  ['就活につながる','首都圏の企業やスタートアップの長期インターンを、\n在学中に経験できます。'],
  ['お金はかからない','学生の利用は無料です。登録はメールアドレスだけで済みます。'],
 ],1.7,0.82,2.8);}

// 6 お願いしたい広報
{const s=content('04　お願いしたい広報の形','できる形を、ご一緒に選ばせてください');
 rows(s,[
  ['SNSでの紹介','学生局のInstagramやXで、zaitoを紹介する投稿をお願いしたいです。\nストーリーだけでも構いません。'],
  ['学内向けの配信','LINEやメールなど、学生局が九大生に届けている連絡の中で、\nzaitoを紹介していただけないでしょうか。'],
  ['冊子・新歓の資料','新入生向けの冊子や新歓の資料に、在宅で働く選択肢として\n載せていただけないでしょうか。'],
  ['一緒に企画する','九大生向けの「在宅バイト・長期インターンの探し方」\nオンライン説明会などを、一緒に開けたらうれしいです。'],
 ],1.6,0.86,2.5);}

// 7 用意するもの
{const s=content('05　zaitoで用意するもの','学生局のみなさんの手間は、できるだけかけません');
 const cols=[['文面と画像','投稿の文面と画像は、zaitoで作ります。学生局の発信の雰囲気に合わせて直します。'],['専用のリンク','学生局専用のリンクをお渡しします。何人が見て、何人が登録したかを、あとでお伝えします。'],['九大生向けの求人','九大生が応募しやすい求人を選んで、紹介のページにまとめます。']];
 cols.forEach(([h,d],i)=>{const x=0.7+i*2.95; line(s,x,1.75,2.7,i===0?BLUE:LINE,i===0?2:0.75);
  T(s,h,{x,y:1.95,w:2.7,h:0.4,fontSize:15,bold:true,color:NAVY});
  T(s,d,{x,y:2.45,w:2.7,h:1.5,fontSize:12.5,color:G1,lineSpacingMultiple:1.15});});
 T(s,'学生局のみなさんに費用がかかることはありません。九大生に役立つ情報のひとつとして、\nご紹介いただけたらうれしいです。',{x:0.7,y:3.95,w:8.6,h:0.6,fontSize:12,color:G1});}

// 8 お聞きしたいこと
{const s=content('06　お聞きしたいこと','九大生のことを、教えていただけるとうれしいです');
 rows(s,[
  ['学生局の発信','ふだん使っているSNSやLINE、届いている学生の数。\n企業やサービスの紹介を受けるときの決まりがあれば。'],
  ['九大生のアルバイト','どんなアルバイトをしている人が多いか。\n在宅の仕事や長期インターンへの関心はどのくらいあるか。'],
  ['ほかの窓口','大学のキャリア支援や、ほかの学生団体など、\nあわせて相談するとよい窓口があれば。'],
 ],1.7,1.02,2.6);}

// 9 最後
{const s=pres.addSlide(); s.background={color:'FFFFFF'};
 logo(s,0.7,0.6,26);
 T(s,'九大生に、働く選択肢を一緒に届けませんか',{x:0.7,y:1.45,w:8.6,h:0.6,fontSize:24,bold:true,color:NAVY});
 const st=[['01','広報の形を決める','本日のお話をもとに、無理のない形と時期を決めます。'],['02','文面・画像を作る','zaitoが案を作り、学生局のみなさんに確かめていただきます。'],['03','発信して、結果を共有','専用リンクの結果を、見た人数と登録した人数でお伝えします。']];
 st.forEach(([n,h,d],i)=>{const x=0.7+i*2.95; line(s,x,2.45,2.7);
  T(s,n,{x,y:2.6,w:2.7,h:0.4,fontSize:18,bold:true,color:BLUE,fontFace:EN});
  T(s,h,{x,y:3.05,w:2.7,h:0.4,fontSize:14,bold:true,color:NAVY});
  T(s,d,{x,y:3.5,w:2.7,h:0.9,fontSize:12,color:G1,lineSpacingMultiple:1.15});});
 T(s,'zaito 運営｜info@zaito-work.com｜zaito-work.com',{x:0.7,y:4.85,w:8.6,h:0.3,fontSize:11,color:G2});}

pres.writeFile({fileName:'zaito_九州大学学生局_ご相談.pptx'}).then(()=>console.log('ok'));
