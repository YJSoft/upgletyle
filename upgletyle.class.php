<?php
    /**
     * @class  upgletyle
     * @author UPGLE (admin@upgle.com)
     * @brief  upgletyle module main class
     **/

    require_once(_XE_PATH_.'modules/upgletyle/upgletyle.info.php');

    class upgletyle extends ModuleObject {

        protected function enableManagementForms() {
            VirtualSite::enableManagementForms();
            if (Context::get('is_logged')) {
                // Older XE cores read the token as soon as this script loads.
                Context::loadFile(array('./modules/module/tpl/js/virtual_site_forms.js', 'body', '', 0));
            }
        }

        protected function isInstalledUpgletylePlugin($name) {
            return is_string($name) && preg_match('/^upgletyle_plugin_[a-z0-9_]+$/D',$name)
                && is_file(_XE_PATH_.'modules/'.$name.'/'.$name.'.class.php');
        }

        /**
         * @berif default mid
         **/
        var $upgletyle_mid = 'upgletyle';

        /**
         * @berif default skin
         **/
        var $skin = 'happyLetter';
        var $mskin = 'default';

        // post list
        var $post_style = 'content';//,'summary','list'
        var $post_list_count = 1;

        // list count
        var $comment_list_count = 30;
        var $guestbook_list_count = 30;

        // guestbook and comment input require
        var $input_email = 'R';//,'Y','N;
        var $input_website = 'R';//'Y','N';

        var $post_editor_skin = null;
        var $post_use_prefix = 'Y';//'Y','N';
        var $post_use_suffix = 'Y';//'Y','N';

        var $search_option = array('title','content','title_content','comment','user_name','nick_name','user_id','tag'); ///< 검색 옵션
        var $order_target = array('list_order', 'update_order', 'regdate', 'voted_count', 'readed_count', 'comment_count', 'title'); // 정렬 옵션

        var $add_triggers = array(
            array('display', 'upgletyle', 'controller', 'triggerMemberMenu', 'before'),
            array('comment.insertComment', 'upgletyle', 'controller', 'triggerInsertComment', 'after'),
            array('comment.deleteComment', 'upgletyle', 'controller', 'triggerDeleteComment', 'after'),
            array('trackback.insertTrackback', 'upgletyle', 'controller', 'triggerInsertTrackback', 'after'),
            array('trackback.deleteTrackback', 'upgletyle', 'controller', 'triggerDeleteTrackback', 'after'),
            array('moduleHandler.proc', 'upgletyle', 'controller', 'triggerApplyLayout', 'after'),
            array('module.deleteModule', 'upgletyle', 'controller', 'triggerDeleteModule', 'after'),
            array('moduleHandler.init', 'upgletyle', 'controller', 'triggerModuleInitBefore', 'before')
        );

        private function installTriggers() {
            $model = getModel('module');
            $controller = getController('module');
            foreach ($this->add_triggers as $trigger) {
                list($name, $module, $type, $method, $position) = $trigger;
                if ($model->getTrigger($name, $module, $type, $method, $position)) continue;
                $result = $controller->insertTrigger($name, $module, $type, $method, $position);
                if (!$result->toBool() && !$model->getTrigger($name, $module, $type, $method, $position)) return $result;
            }
            return new BaseObject();
        }

        function moduleInstall() {
            $result = $this->installTriggers();
            // XE's install controller discards the return value from moduleInstall().
            if (!$result->toBool()) throw new Exception('msg_db_query_failed');
            return $result;
        }

        function checkUpdate() {
            $model = getModel('module');
            foreach ($this->add_triggers as $trigger) {
                if (!$model->getTrigger($trigger[0], $trigger[1], $trigger[2], $trigger[3], $trigger[4])) return true;
            }
            $db = DB::getInstance();
            return !$db->isColumnExists('upgletyle', 'category_list_count') || !$db->isColumnExists('upgletyle', 'permalink');
        }

        function moduleUpdate() {
            $result = $this->installTriggers();
            if (!$result->toBool()) return $result;

            $db = DB::getInstance();
            if (!$db->isColumnExists('upgletyle', 'category_list_count')) {
                $db->addColumn('upgletyle', 'category_list_count', 'number', 2, 30, true);
            }
            if (!$db->isColumnExists('upgletyle', 'permalink')) {
                $db->addColumn('upgletyle', 'permalink', 'varchar', 40, 'permalink_default');
            }
            if ($this->checkUpdate()) return new BaseObject(-1, 'msg_db_query_failed');
            return new BaseObject(0, 'success_updated');
        }

        /**
         * @brief recompile cache
         **/
        function recompileCache() {
        }


        function checkXECoreVersion($requried_version){
			$result = version_compare(__ZBXE_VERSION__,$requried_version,'>=');
			if($result != 1) return false;

			return true;
        }
    }
?>
