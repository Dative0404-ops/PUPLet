import type { ReactNode } from "react"
import { cn } from "cn"
import { Card, CardContent } from "@/components/ui/card"

type Trend = "up" | "down" | "flat"

type StatCardProps = {
  label: string
  value: ReactNode
  icon?: ReactNode
  hint?: string
  trend?: Trend
  className?: string
}

const TREND_STYLE: Record<Trend, string> = {
  up: "text-success-solid",
  down: "text-danger-solid",
  flat: "text-muted-foreground",
}

const TREND_GLYPH: Record<Trend, string> = {
  up: "▲",
  down: "▼",
  flat: "—",
}

function StatCard({ label, value, icon, hint, trend, className }: StatCardProps) {
  return (
    <Card className={className}>
      <CardContent className="flex items-start justify-between gap-3">
        <div className="min-w-0 space-y-1">
          <p className="text-sm font-medium text-muted-foreground">{label}</p>
          <p className="font-heading text-2xl leading-tight font-semibold tabular-nums">{value}</p>
          {hint && (
            <p className={cn("text-xs", trend ? TREND_STYLE[trend] : "text-muted-foreground")}>
              {trend && <span aria-hidden="true">{TREND_GLYPH[trend]} </span>}
              {hint}
            </p>
          )}
        </div>
        {icon && (
          <div className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-soft text-primary-soft-foreground [&_svg]:size-4">
            {icon}
          </div>
        )}
      </CardContent>
    </Card>
  )
}

export { StatCard }
