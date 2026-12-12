import { Construction, ArrowLeft } from 'lucide-react';
import { useState, useEffect } from 'react';
import { Button } from '@/components/ui/button';
import { 
    Card, 
    CardContent, 
    CardDescription, 
    CardFooter, 
    CardHeader, 
    CardTitle 
} from '@/components/ui/card';

export default function NotImplemented() {
    const [isVisible, setIsVisible] = useState(false);

    useEffect(() => {
        // Trigger the animation shortly after the component mounts
        const timer = setTimeout(() => {
            setIsVisible(true);
        }, 100);

        return () => clearTimeout(timer);
    }, []);

    return (
        <div className="flex min-h-[60vh] items-center justify-center px-6">
            <div 
                className={`w-full max-w-md transition-all duration-700 ease-out transform ${
                    isVisible ? 'opacity-100 scale-100 translate-y-0' : 'opacity-0 scale-95 translate-y-8'
                }`}
            >
                {/* Using a dashed border to give it a "work in progress" feel */}
                <Card className="border-2 border-dashed shadow-sm">
                    <CardHeader className="flex flex-col items-center text-center space-y-4 pb-2">
                        <div className="flex h-16 w-16 items-center justify-center rounded-full bg-zinc-100 dark:bg-zinc-900">
                            <Construction className="h-8 w-8 text-zinc-500 animate-pulse" />
                        </div>
                        
                        <div className="space-y-1.5">
                            <CardTitle className="text-2xl font-bold tracking-tight">
                                Under Construction
                            </CardTitle>
                            <CardDescription className="text-base">
                                Feature Not Implemented Yet
                            </CardDescription>
                        </div>
                    </CardHeader>
                    
                    <CardContent className="text-center text-sm text-muted-foreground pb-6 pt-2">
                        We are currently working on bringing this feature to life. It is planned for a future update, so please check back later!
                    </CardContent>
                    
                    <CardFooter className="flex justify-center">
                        <Button 
                            variant="outline" 
                            onClick={() => window.history.back()}
                            className="transition-transform hover:-translate-x-1"
                        >
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Go Back
                        </Button>
                    </CardFooter>
                </Card>
            </div>
        </div>
    );
}
