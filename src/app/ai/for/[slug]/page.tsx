import { notFound, permanentRedirect } from "next/navigation";

// 営業メールで案内した /ai/for/jobs は、求人サイト向けページ（/ai/jobs）へ転送する
export function generateStaticParams() {
  return [{ slug: "jobs" }];
}

export default async function VerticalPage({ params }: PageProps<"/ai/for/[slug]">) {
  if ((await params).slug !== "jobs") notFound();
  permanentRedirect("/ai/jobs");
}
