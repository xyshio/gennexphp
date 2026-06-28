import { useEffect, useMemo, useRef } from "react";
import {
  Background,
  BackgroundVariant,
  Controls,
  MiniMap,
  ReactFlow,
  useReactFlow,
  type Edge,
  type Node,
} from "@xyflow/react";
import "@xyflow/react/dist/style.css";
import {
  buildTreeLayout,
  type TreeNodeData,
} from "@/lib/treeLayout";
import type { Person, Relationship } from "@/lib/types";
import { useLocale } from "@/components/LocaleProvider";
import { TreeNode } from "./TreeNode";

type Props = {
  persons: Person[];
  relationships: Relationship[];
  rootId: string;
  depthUp: number;
  depthDown: number;
};

const NODE_TYPES = { person: TreeNode };

export function TreeCanvas({
  persons,
  relationships,
  rootId,
  depthUp,
  depthDown,
}: Props) {
  const { t } = useLocale();
  const { nodes, edges, rootMissing } = useMemo(
    () =>
      buildTreeLayout({
        persons,
        relationships,
        rootId,
        depthUp,
        depthDown,
      }),
    [persons, relationships, rootId, depthUp, depthDown],
  );

  const flowNodes = useMemo<Node[]>(
    () =>
      nodes.map((n) => ({
        id: n.id,
        type: "person",
        position: n.position,
        data: n.data as unknown as Record<string, unknown>,
        width: n.width,
        height: n.height,
        draggable: false,
        selectable: true,
      })),
    [nodes],
  );

  const flowEdges = useMemo<Edge[]>(() => {
    const parentChild = edges
      .filter((e) => e.kind === "parent-child")
      .map<Edge>((e) => ({
        id: e.id,
        source: e.source,
        target: e.target,
        type: "step",
        animated: false,
        style: { stroke: "rgb(148 163 184)", strokeWidth: 1.75 },
      }));
    const marriages = edges
      .filter((e) => e.kind === "marriage")
      .map<Edge>((e) => ({
        id: e.id,
        source: e.source,
        sourceHandle: "left",
        target: e.target,
        targetHandle: "right",
        type: "straight",
        animated: false,
        style: {
          stroke: e.divorced ? "rgb(148 163 184)" : "rgb(244 114 182)",
          strokeWidth: 1.5,
          strokeDasharray: e.divorced ? "6 3" : undefined,
        },
      }));
    return [...marriages, ...parentChild];
  }, [edges]);

  if (rootMissing) {
    return (
      <div className="flex h-full items-center justify-center text-sm italic text-ink-muted">
        {t("tree.emptyRoot")}
      </div>
    );
  }

  if (flowNodes.length === 0) {
    return (
      <div className="flex h-full items-center justify-center text-sm italic text-ink-muted">
        {t("tree.emptyView")}
      </div>
    );
  }

  return (
    <ReactFlow
      nodes={flowNodes}
      edges={flowEdges}
      nodeTypes={NODE_TYPES}
      minZoom={0.05}
      maxZoom={2}
      proOptions={{ hideAttribution: true }}
      nodesDraggable={false}
      panOnScroll
      selectionOnDrag={false}
    >
      <CenterOnRoot rootId={rootId} nodes={flowNodes} />
      <Background
        variant={BackgroundVariant.Dots}
        gap={20}
        size={1}
        color="rgb(226 232 240)"
      />
      <Controls showInteractive={false} />
      <MiniMap
        zoomable
        pannable
        maskColor="rgba(15, 23, 42, 0.08)"
        nodeColor={(n) => {
          const d = n.data as unknown as TreeNodeData;
          if (d.isRoot) return "rgb(139 92 246)";
          if (d.person.sex === "M") return "rgb(56 189 248)";
          if (d.person.sex === "F") return "rgb(244 114 182)";
          return "rgb(148 163 184)";
        }}
      />
    </ReactFlow>
  );
}

function CenterOnRoot({
  rootId,
  nodes,
}: {
  rootId: string;
  nodes: Node[];
}) {
  const flow = useReactFlow();
  const rafRef = useRef<number | null>(null);

  useEffect(() => {
    if (!rootId) return;
    const root = nodes.find((n) => n.id === rootId);
    if (!root) return;
    const w = (root.width ?? 200) as number;
    const h = (root.height ?? 100) as number;
    const cx = root.position.x + w / 2;
    const cy = root.position.y + h / 2;
    rafRef.current = requestAnimationFrame(() => {
      flow.setCenter(cx, cy, { zoom: 1, duration: 400 });
    });
    return () => {
      if (rafRef.current != null) cancelAnimationFrame(rafRef.current);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [rootId, nodes]);

  return null;
}
