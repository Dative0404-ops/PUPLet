import { Link } from "react-router-dom"
import { Search } from "lucide-react"
import { Button } from "@/components/ui/button"
import { EmptyState } from "@/components/ui/empty-state"

function NotFoundPage() {
  return (
    <main className="flex min-h-dvh items-center justify-center bg-background p-4">
      <EmptyState
        className="w-full max-w-md border-solid"
        icon={<Search />}
        title="Page not found"
        description="The link may be broken, or the page may have moved."
        action={
          <Button render={<Link to="/" />} nativeButton={false}>
            Back to start
          </Button>
        }
      />
    </main>
  )
}

export default NotFoundPage
