<?php

namespace AddonModule\RealtimeRegisterSsl;

/**
 * Description of Addon
 *
 * @SuppressWarnings(PHPMD)
 */
class Server extends \AddonModule\RealtimeRegisterSsl\addonLibs\process\AbstractMainDriver
{
    /**
     * Return Tempalates Path
     *
     * @param boolean $relative
     * @return string
     */
    static function getModuleTemplatesDir($relative = false)
    {
        $dir = ($relative)?'':(__DIR__.DS);

        $dir .= 'templates'.DS;

        if(self::I()->isAdmin()) {
            return $dir.'admin';
        } else {
            $template = $GLOBALS['CONFIG']['Template'];

            if(file_exists(__DIR__ . DS . 'templates' .DS.'clientarea'.DS.$template)) {
                return $dir.'clientarea'.DS.$template;
            } else {
                return $dir.'clientarea'.DS.'default';
            }
        }
    }

    public function getAssetsURL()
    {
        if ($this->isAdmin()) {
            return '../modules/servers/' . $this->configuration()->systemName . '/templates/admin/assets';
        } else {
            return 'modules/servers/' . $this->configuration()->systemName
                . '/' . self::getModuleTemplatesDir(true) . '/assets';
        }
    }

    public function getType()
    {
        return 'server';
    }

    public static function getMainDIR()
    {
        return __DIR__;
    }

    public static function getUrl()
    {
        return false;
    }

    static function genJSONUrl($page)
    {
        if(self::I()->isAdmin()) {
            return false;
        } else {
            return 'modules/servers/' . self::I()->configuration()->systemName
                . '/' . self::getModuleTemplatesDir(true) . '/assets';
        }
    }

    /**
     * Get HTML Client Ara Page
     *
     * @param array $params
     * @param array $input
     * @return string
     */
    static function getHTMLClientAreaPage($params,$input
    ){
        try{
            self::I()->isAdmin(false);
            self::I()->setMainLangContext();
            try {
                $page   = empty($input['addon-page'])?'home':$input['addon-page'];
                $action = empty($input['addon-action'])?'index':$input['addon-action'];

                $input['params'] = $params;

                $output = [
                    'templatefile' => self::I()->getModuleTemplatesDir(true).'/main'
                ];

                $vars['assetsURL'] = self::I()->getAssetsURL();
                $vars['mainJSONURL'] = 'clientarea.php?action=productdetails&id='.$params['serviceid'].'&json=true';

                list($content,$success,$error) = self::I()->runController($page,$action,$input,'HTML');

                if (self::I()->isDebug()) {
                    $html = '<div style="color: #a94442;background-color: #f2dede;border-color: #dca7a7;font-size:20px;padding:10px;"><strong>Module is under development Mode!!!!!!!!!!!!!!!</strong></div>';

                    if ($langs = addonLibs\Lang::getMissingLangs()) {
                        $html .= '<pre>';
                        foreach ($langs as $lk => $lang) {
                            $html .= $lk." = '".$lang."';\n";
                        }
                        $html .= '</pre>';
                    }
                    $content = $html.$content;
                }
                $vars['content'] = $content;
                $vars['success'] = $success;
                $vars['error'] = $error;
            } catch (\Exception $ex) {
                self::dump($ex);
                \AddonModule\RealtimeRegisterSsl\addonLibs\error\Register::register($ex);
                $vars['error'] = \AddonModule\RealtimeRegisterSsl\addonLibs\Lang::absoluteT('generalError');
                if (method_exists($ex, 'getToken')) {
                    $vars['error'] .= ' '.\AddonModule\RealtimeRegisterSsl\addonLibs\Lang::absoluteT('token').$ex->getToken();
                }
            }

            $output['vars'] = $vars;
            return $output;
        } catch (\Exception $ex) {
            self::dump($ex);
            return $ex->getMessage();
        }
    }

    /**
     * Get Json Client Ara Page
     *
     * @param array $params
     * @param array $input
     * @return string
     */
    static function getJSONClientAreaPage($params,array $input = [])
    {
        try {
            self::I()->isAdmin(false);
            self::I()->setMainLangContext();
            $content = [];

            $page   = empty($input['addon-page'])?'home':$input['addon-action'];
            $action = empty($input['addon-action'])?'index':$input['addon-action'];

            $input['params'] = $params;

            try {
                list($result,$success,$error) = self::I()->runController($page,$action,$input,'JSON');

                if ($error) {
                    $content['error']  = $error;
                    $content['result'] = 'error';
                } elseif($success) {
                    $content['success'] = $success;
                    $content['result']  = 'success';
                }

                if ($langs = addonLibs\Lang::getMissingLangs()) {
                    $html = '<pre>';
                    foreach ($langs as $lk => $lang) {
                        $html .= $lk." = '".$lang."';\n";
                    }
                    $html .= '</pre>';

                    $content['error']  = $html;
                    $content['result'] = 'error';
                }
                $content['data']    = $result;
            } catch (\Exception $ex) {
                self::dump($ex);
                $content['result'] = 'error';
                \AddonModule\RealtimeRegisterSsl\addonLibs\error\Register::register($ex);
                if ($ex->getMessage()) {
                    $content['error'] = $ex->getMessage();
                } else {
                    $content['error'] = \AddonModule\RealtimeRegisterSsl\addonLibs\Lang::absoluteT('generalError');
                }

                if (method_exists($ex, 'getToken')) {
                    $content['error'] .= ' '.\AddonModule\RealtimeRegisterSsl\addonLibs\Lang::absoluteT('token').$ex->getToken();
                }
            }

            return '<JSONRESPONSE#'.json_encode($content).'#ENDJSONRESPONSE>';
        } catch (\Exception $ex) {
            self::dump($ex);
            return $ex->getMessage();
        }
    }
}
