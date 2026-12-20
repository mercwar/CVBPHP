<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbWindowDragSizer.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbWin32HitRouter.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbCookieStore.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbWin32MessageDispatcher.php';

class CvbWin32EventLoop
{
    public const WM_QUIT   = 0x0012;
    public const PM_REMOVE = 0x0001;

    private CvbWin32Bridge $bridge;
    public CvbWindowDragSizer $dragSizer;
    public CvbWin32HitRouter $hitRouter;
    public CvbWin32MessageDispatcher $dispatcher;

    public function __construct(CvbWin32Bridge $bridge)
    {
        $this->bridge     = $bridge;
        $this->dragSizer  = new CvbWindowDragSizer($bridge);
        $this->hitRouter  = new CvbWin32HitRouter($bridge, $this->dragSizer);
        $this->dispatcher = new CvbWin32MessageDispatcher($bridge, $this->dragSizer, $this->hitRouter);
    }

    public function run(object $form): void
    {
        @set_time_limit(0);

        $hwndFrame  = (int) ($form->hwndMdiFrame ?? $form->hwnd);
        $hwndClient = (int) ($form->hwndMdiClient ?? 0);
        if ($hwndFrame === 0) {
            return;
        }

        $hwndToControl = array_flip($form->childHwnds);
        $msgPtr        = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(48));
        $rectPtr       = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(16));
        $ptPtr         = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(8));
        $psPtr         = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(72));
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', array($msgPtr, 48));

        $this->hitRouter->syncMdiClientToFrame($hwndFrame, $hwndClient, $rectPtr, $form);
        $this->dispatcher->paintRouter->invalidateSidebarLabels($form);
        $this->dragSizer->captureInitialBounds($form->hwnd, $rectPtr);

        while ($this->bridge->callWin32('user32.dll', 'IsWindow', array($hwndFrame)) !== 0) {
            if (isset($form->trayIcon) && $form->trayIcon instanceof CvbTrayIcon) {
                if (!$form->trayIcon->pollTrayClick($form, $ptPtr, $rectPtr)) {
                    break;
                }
            }

            if ($this->bridge->callWin32('user32.dll', 'PeekMessageA', array($msgPtr, 0, 0, 0, self::PM_REMOVE)) === 0) {
                $this->bridge->callWin32('kernel32.dll', 'Sleep', array(8));
                continue;
            }

            $uMsg = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($msgPtr, 8));
            if ($uMsg === self::WM_QUIT) {
                break;
            }

            $keepRunning = $this->dispatcher->handleMessage(
                $form,
                $hwndFrame,
                $hwndClient,
                $hwndToControl,
                $msgPtr,
                $rectPtr,
                $ptPtr,
                $psPtr
            );

            if (!$keepRunning) {
                break;
            }
        }

        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($psPtr));
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($ptPtr));
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($rectPtr));
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($msgPtr));
    }
}
