"use client";
import { useDroppable } from "@dnd-kit/core";
import { cn, statusStyles } from "@/lib/utils";
import { ColunaCanvas } from "@/types/kanban";

export function KanbanColumn({ coluna, children }: { coluna: ColunaCanvas, children: React.ReactNode }) {
  const { setNodeRef, isOver } = useDroppable({
    id: `coluna-${coluna.id}`,
    data: { statusId: coluna.id }
  });

  const style = statusStyles[coluna.nome] || statusStyles["Recebido"];

  return (
    <div 
      ref={setNodeRef} 
      className={cn(
        "w-full max-w-none shrink-0 snap-start min-w-0 flex flex-col rounded-xl border border-white/90 bg-white/70 p-1.5 shadow-[0_3px_12px_rgba(15,23,42,0.035)] transition-all duration-200 sm:w-auto sm:max-w-none sm:shrink sm:bg-white/50",
        isOver ? "bg-blue-50 ring-2 ring-jc-blue/25 ring-dashed" : ""
      )}
    >
      <div className={cn(
        "mb-1.5 grid grid-cols-[minmax(0,1fr)_auto] items-start gap-1.5 rounded-lg border px-1.5 py-1.5 shadow-sm",
        style.bg, style.border
      )}>
        <span className={cn("min-w-0 break-normal pr-1 text-[11px] font-extrabold uppercase leading-tight tracking-normal [overflow-wrap:normal] sm:text-xs", style.text)}>
          {coluna.nome}
        </span>
        <span className="shrink-0 rounded-full bg-white/90 px-1.5 text-xs font-bold text-slate-600">
          {coluna.veiculos.length}
        </span>
      </div>

      <div className="flex flex-col gap-1.5 min-h-10">
        {coluna.veiculos.length > 0 ? children : (
          <p className="rounded-lg border border-dashed border-slate-200 bg-white/60 px-2 py-3 text-center text-xs font-medium text-slate-500">
            Nenhum veículo nesta etapa
          </p>
        )}
      </div>
    </div>
  );
}
