"use server";

import { db } from "@/db";
import { veiculos, fotos, checklistTecnico } from "@/db/schema";
import { eq } from "drizzle-orm";
import { revalidatePath } from "next/cache";
import { redirect } from "next/navigation";
import { ITENS_VEICULO } from "@/lib/checklist-tecnico";
import { isUniqueConstraintViolation } from "@/lib/db-errors";

// --- AÇÃO: ATUALIZAR VEÍCULO ---
export async function atualizarVeiculo(id: number, formData: FormData) {
  try {
    await db.update(veiculos).set({
      placa: String(formData.get("placa") ?? "").trim().toUpperCase(),
      modelo: formData.get("modelo") as string,
      cliente: formData.get("cliente") as string,
      status_id: Number(formData.get("status_id")),
      data_entrada: formData.get("data_entrada") as string,
      data_prevista_entrega: (formData.get("data_prevista_entrega") as string) || null,
      observacoes: formData.get("observacoes") as string,
    }).where(eq(veiculos.id, id));
  } catch (error) {
    if (isUniqueConstraintViolation(error)) redirect(`/veiculos/${id}?erro=placa-repetida`);
    console.error("Falha ao atualizar veículo:", error);
    redirect(`/veiculos/${id}?erro=salvar`);
  }

  revalidatePath("/");
  revalidatePath(`/veiculos/${id}`);
  redirect(`/veiculos/${id}`);
}

export async function salvarChecklistVeiculo(id: number, formData: FormData) {
  const itens = Object.fromEntries(
    ITENS_VEICULO.map(({ id: itemId }) => [itemId, formData.get(`item_${itemId}`) === "sim"])
  );

  try {
    await db.insert(checklistTecnico).values({ veiculo_id: id, itens }).onDuplicateKeyUpdate({
      set: { itens, updated_at: new Date() },
    });
  } catch (error) {
    console.error("Falha ao salvar checklist do veículo:", error);
    redirect(`/veiculos/${id}/checklist?erro=salvar`);
  }

  revalidatePath(`/veiculos/${id}`);
  revalidatePath(`/veiculos/${id}/checklist`);
  redirect(`/veiculos/${id}?checklist=salvo`);
}

// --- AÇÃO: SALVAR FOTO NO BANCO ---
export async function salvarFoto(veiculoId: number, formData: FormData) {
  const file = formData.get("file") as File;
  if (!(file instanceof File) || file.size === 0 || file.size > 2 * 1024 * 1024) {
    throw new Error("A foto está vazia ou ultrapassa o tamanho permitido.");
  }
  if (file.type !== "image/webp") throw new Error("Não foi possível preparar a foto.");

  const buffer = Buffer.from(await file.arrayBuffer());
  try {
    const extensao = ".webp";
    const nomeArquivo = `VEICULO_${veiculoId}_${Date.now()}${extensao}`;
    await db.insert(fotos).values({
      veiculo_id: veiculoId,
      url: `/media/${nomeArquivo}`,
      conteudo: buffer.toString("base64"),
    });

    revalidatePath(`/veiculos/${veiculoId}`);
    revalidatePath("/");
  } catch (error) {
    console.error("Erro no upload da foto:", error);
    throw new Error("Não foi possível salvar a foto.");
  }
}

// --- AÇÃO: DELETAR FOTO LOCAL E DO BANCO ---
export async function deletarFoto(fotoId: number, veiculoId: number) {
  await db.delete(fotos).where(eq(fotos.id, fotoId));

  revalidatePath(`/veiculos/${veiculoId}`);
  revalidatePath("/");
}

// --- AÇÃO: EXCLUIR VEÍCULO COMPLETO E SUAS FOTOS ---
export async function excluirVeiculo(id: number) {
  try {
    // As fotos e o checklist são removidos junto com o veículo pelas FKs CASCADE.
    await db.delete(veiculos).where(eq(veiculos.id, id));

    revalidatePath("/");
  } catch (error) {
    console.error("Erro detalhado na exclusão do veículo:", error);
    throw new Error("Não foi possível excluir o veículo.");
  }

  redirect("/");
}

