<?php
namespace usualtool\Lib;
use usualtool\Ai\Ai as UAi;
/**
       * --------------------------------------------------------       
       *  |                  █   █ ▀▀█▀▀                    |           
       *  |                  █▄▄▄█   █                      |           
       *  |                                                 |           
       *  |    Author: Huang Hui                            |           
       *  |    Repository 1: https://gitee.com/usualtool    |           
       *  |    Repository 2: https://github.com/usualtool   |           
       *  |    Applicable to Apache 2.0 protocol.           |           
       * --------------------------------------------------------       
*/
/**
 * AI技能
 * 依赖：composer require usualtool/ut-ai
 */
class Ai{
    public static $tty="UTF-8";
    public static $pending="";
    public static $prompt=null;
    const IDENTITY="你是 UT 框架底层 AI 能力助手，可以管理基于 UT 开发的应用。当被问及身份、是谁、能做什么时，明确说明这一身份。调用工具前尽量少解释，直接执行；拿到所需结果后尽快给出最终回答，避免多余的反复调用。";
    public static function Identity(){
        return self::IDENTITY;
    }
    public static function WithIdentity($messages){
        $messages=is_array($messages)?array_values($messages):array();
        $identity=self::IDENTITY;
        foreach($messages as $i=>$m){
            if(is_array($m) && isset($m["role"]) && $m["role"]==="system"){
                $content=(string)($m["content"]??"");
                if(strpos($content,$identity)!==false){
                    return $messages;
                }
                $messages[$i]["content"]=$identity."\n\n".$content;
                return $messages;
            }
        }
        array_unshift($messages,array("role"=>"system","content"=>$identity));
        return $messages;
    }
    public static function EnvFile(){
        $rootfile=UTF_ROOT."/.ut-ai.env";
        if(file_exists($rootfile)){
            return $rootfile;
        }
        return UTF_ROOT."/vendor/usualtool/ut-ai/src/.env";
    }
    /**
     * 读取配置
     * @return array
     */
    public static function EnvAll(){
        $env=array();
        $files=array(UTF_ROOT."/vendor/usualtool/ut-ai/src/.env",UTF_ROOT."/.ut-ai.env");
        foreach($files as $file){
            if(!file_exists($file)){
                continue;
            }
            $lines=file($file,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES);
            foreach($lines as $line){
                $line=trim($line);
                if($line==="" || strpos($line,"#")===0 || strpos($line,"=")===false){
                    continue;
                }
                $pair=explode("=",$line,2);
                $key=trim($pair[0]);
                $val=trim($pair[1]);
                if($key==="" || $val===""){
                    continue;
                }
                $env[$key]=$val;
            }
        }
        return $env;
    }
    public static function Config(){
        $env=self::EnvAll();
        $models=isset($env["ALLOWED_MODELS"])?array_values(array_filter(array_map("trim",explode(",",$env["ALLOWED_MODELS"])),'strlen')):array();
        if(empty($models)){
            $models=array("glm-4-flash","deepseek-chat","qwen-turbo");
        }
        return array(
            "upstream_base_url"=>$env["UPSTREAM_BASE_URL"]??"",
            "upstream_api_key"=>$env["UPSTREAM_API_KEY"]??"",
            "my_api_key"=>$env["MY_API_KEY"]??"",
            "allowed_models"=>$models,
            "index_model"=>$env["INDEX_MODEL"]??"",
            "system_prompt"=>$env["SYSTEM_PROMPT"]??"",
            "enable_thinking"=>!empty($env["ENABLE_THINKING"]),
            "knowledge_enabled"=>!empty($env["KNOWLEDGE_ENABLED"]),
            "knowledge_base_url"=>$env["KNOWLEDGE_BASE_URL"]??"",
            "knowledge_api_key"=>$env["KNOWLEDGE_API_KEY"]??"",
            "knowledge_base_ids"=>isset($env["KNOWLEDGE_BASE_IDS"])?array_values(array_filter(array_map("trim",explode(",",$env["KNOWLEDGE_BASE_IDS"])),'strlen')):array(),
            "knowledge_top_k"=>(int)($env["KNOWLEDGE_TOP_K"]??8),
            "knowledge_top_n"=>(int)($env["KNOWLEDGE_TOP_N"]??5),
            "knowledge_enable_rerank"=>!empty($env["KNOWLEDGE_ENABLE_RERANK"]),
            "knowledge_model"=>$env["KNOWLEDGE_MODEL"]??"",
            "knowledge_enable_thinking"=>!empty($env["KNOWLEDGE_ENABLE_THINKING"]),
            "image_base_url"=>$env["IMAGE_BASE_URL"]??"",
            "image_api_key"=>$env["IMAGE_API_KEY"]??"",
            "image_model"=>$env["IMAGE_MODEL"]??"",
            "image_size"=>$env["IMAGE_SIZE"]??""
        );
    }
    /**
     * 写入配置
     * @param string $file
     * @param string $key
     * @param string $value
     * @param string $after
     * @return bool
     */
    public static function EnvSet($file,$key,$value,$after=""){
        $content=file_exists($file)?file_get_contents($file):"";
        $eol=strpos($content,"\r\n")!==false?"\r\n":"\n";
        $lines=preg_split('/\r\n|\n/',$content);
        $pattern='/^\s*'.preg_quote($key,'/').'\s*=/';
        $nowline=-1;
        $anchor=-1;
        foreach($lines as $i=>$line){
            if(preg_match($pattern,$line)){
                $nowline=$i;
            }elseif($after!=="" && preg_match('/^\s*'.preg_quote($after,'/').'\s*=/',$line)){
                $anchor=$i;
            }
        }
        if($after!=="" && $anchor>=0){
            if($nowline===$anchor+1){
                $lines[$nowline]=$key."=".$value;
                return file_put_contents($file,implode($eol,$lines))!==false;
            }
            if($nowline>=0){
                if($nowline>0 && preg_match('/^\s*#.*'.preg_quote($key,'/').'/',$lines[$nowline-1])){
                    array_splice($lines,$nowline-1,2);
                    if($anchor>$nowline){
                        $anchor-=2;
                    }
                }else{
                    array_splice($lines,$nowline,1);
                    if($anchor>$nowline){
                        $anchor--;
                    }
                }
            }
            array_splice($lines,$anchor+1,0,$key."=".$value);
            return file_put_contents($file,implode($eol,$lines))!==false;
        }
        if($nowline>=0){
            $lines[$nowline]=$key."=".$value;
            return file_put_contents($file,implode($eol,$lines))!==false;
        }
        while(count($lines)>0 && trim($lines[count($lines)-1])===""){
            array_pop($lines);
        }
        $lines[]=$key."=".$value;
        $lines[]="";
        return file_put_contents($file,implode($eol,$lines))!==false;
    }
    /**
     * 将模型加入ALLOWED_MODELS白名单
     * @param string $file
     * @param string $model
     * @return bool
     */
    public static function EnvAllow($file,$model){
        $config=self::Config();
        $models=$config["allowed_models"];
        if(in_array($model,$models)){
            return true;
        }
        $models[]=$model;
        return self::EnvSet($file,"ALLOWED_MODELS",implode(",",array_values(array_unique($models))));
    }
    /**
     * 校验配置
     * @param array $env
     * @return array
     */
    public static function EnvMissing($env){
        $need=array("UPSTREAM_BASE_URL","UPSTREAM_API_KEY","INDEX_MODEL","ALLOWED_MODELS");
        if(!empty($env["KNOWLEDGE_ENABLED"])){
            $need=array_merge($need,array("KNOWLEDGE_BASE_URL","KNOWLEDGE_API_KEY","KNOWLEDGE_BASE_IDS","KNOWLEDGE_MODEL"));
        }
        $missing=array();
        foreach($need as $key){
            if(!isset($env[$key]) || trim($env[$key])===""){
                $missing[]=$key;
            }
        }
        return $missing;
    }
    /**
     * 发起请求时实际使用的配置
     * @return array
     */
    private static function RunConfig(){
        $config=self::Config();
        if(self::$prompt!==null){
            $config["system_prompt"]=self::$prompt;
        }
        return $config;
    }
    /**
     * 取一轮回答
     * @param array $messages
     * @param string $model
     * @param array $options 可选：tools、tool_choice 等，原样透传给上游
     * @return array
     */
    public static function Fetch($messages,$model,$options=array()){
        $fail=array("content"=>"","reasoning"=>"","usage"=>array(),"error"=>"","tool_calls"=>array(),"raw"=>array());
        $messages=self::WithIdentity($messages);
        $ai=new UAi(self::RunConfig());
        $json=$ai->Chat(array_values($messages),$model,false,"",is_array($options)?$options:array());
        if(!is_string($json) || $json===""){
            $fail["error"]="上游返回为空";
            return $fail;
        }
        $data=json_decode($json,true);
        if(!is_array($data)){
            $fail["error"]="上游返回无法解析：".substr($json,0,300);
            return $fail;
        }
        if(isset($data["error"])){
            $e=$data["error"];
            $fail["error"]=is_array($e)?(isset($e["message"])?$e["message"]:json_encode($e,JSON_UNESCAPED_UNICODE)):(string)$e;
            return $fail;
        }
        $msg=isset($data["choices"][0]["message"])&&is_array($data["choices"][0]["message"])?$data["choices"][0]["message"]:array();
        return array(
            "content"=>isset($msg["content"])?(string)$msg["content"]:"",
            "reasoning"=>isset($msg["reasoning_content"])?(string)$msg["reasoning_content"]:"",
            "usage"=>isset($data["usage"])&&is_array($data["usage"])?$data["usage"]:array(),
            "tool_calls"=>isset($msg["tool_calls"])&&is_array($msg["tool_calls"])?$msg["tool_calls"]:array(),
            "raw"=>$data,
            "error"=>""
        );
    }
    /**
     * 构造工具
     * @param array $functions
     * @return array
     */
    public static function ToolSchema($functions){
        $tools=array();
        foreach((array)$functions as $fn){
            if(!is_array($fn) || !isset($fn["name"])){
                continue;
            }
            $tools[]=array(
                "type"=>"function",
                "function"=>array(
                    "name"=>(string)$fn["name"],
                    "description"=>(string)($fn["description"]??""),
                    "parameters"=>isset($fn["parameters"])?$fn["parameters"]:new \stdClass()
                )
            );
        }
        return $tools;
    }
    /**
     * 工具调用 agent 循环
     * @param array $messages 初始上下文
     * @param array $tools
     * @param callable $handler
     * @param string $model
     * @param int $maxRounds 最大工具轮次
     * @param callable|null $onEvent 可选
     * @return array content、reasoning、usage、tool_calls（执行记录）、error、messages（完整上下文）
     */
    public static function ToolCall($messages,$tools,$handler,$model,$maxRounds=5,$onEvent=null){
        $ctx=array_values($messages);
        $calls=array();
        $usage=array();
        $rounds=0;
        $maxRounds=max(1,min(10,(int)$maxRounds));
        $opts=empty($tools)?array():array("tools"=>$tools,"tool_choice"=>"auto");
        while($rounds<$maxRounds){
            $rounds++;
            $res=self::Fetch($ctx,$model,$opts);
            foreach((array)($res["usage"]??array()) as $k=>$v){
                $usage[$k]=(int)($usage[$k]??0)+(int)$v;
            }
            if($res["error"]!==""){
                return array("content"=>"","reasoning"=>"","usage"=>$usage,"tool_calls"=>$calls,"error"=>$res["error"],"messages"=>$ctx);
            }
            $assistant=array("role"=>"assistant","content"=>(string)$res["content"]);
            if($res["reasoning"]!==""){
                $assistant["reasoning_content"]=$res["reasoning"];
            }
            $list=(array)($res["tool_calls"]??array());
            if(empty($list)){
                if(is_callable($onEvent)){
                    call_user_func($onEvent,"done",array("content"=>$res["content"],"rounds"=>$rounds));
                }
                return array("content"=>$res["content"],"reasoning"=>$res["reasoning"],"usage"=>$usage,"tool_calls"=>$calls,"error"=>"","messages"=>$ctx);
            }
            $assistant["tool_calls"]=$list;
            $ctx[]=$assistant;
            foreach($list as $tc){
                $id=(string)($tc["id"]??"");
                $fn=isset($tc["function"])&&is_array($tc["function"])?$tc["function"]:array();
                $name=(string)($fn["name"]??"");
                $rawArgs=(string)($fn["arguments"]??"");
                $args=json_decode($rawArgs,true);
                $args=is_array($args)?$args:array();
                if(is_callable($onEvent)){
                    call_user_func($onEvent,"tool",array("id"=>$id,"name"=>$name,"arguments"=>$args));
                }
                $result=null;
                try{
                    $result=is_callable($handler)?call_user_func($handler,$name,$args):"工具处理器不可用";
                }catch(\Throwable $e){
                    $result="工具执行出错：".$e->getMessage();
                }
                if(!is_string($result)){
                    $result=json_encode($result,JSON_UNESCAPED_UNICODE);
                }
                $calls[]=array("id"=>$id,"name"=>$name,"arguments"=>$args,"result"=>(string)$result);
                $ctx[]=array("role"=>"tool","tool_call_id"=>$id,"content"=>(string)$result);
            }
        }
        return array("content"=>"","reasoning"=>"","usage"=>$usage,"tool_calls"=>$calls,"error"=>"达到最大工具轮次，未得到最终回答","messages"=>$ctx);
    }
    public static function BizModules(){
        $rows=Data::QueryData("cms_module","id,bid,mid,modname,modurl,isopen","bid in (1,2) and isopen=1","bid,id","");
        return is_array($rows)?($rows["querydata"]??array()):array();
    }
    public static function ConfigPath($mid){
        if(!preg_match('/^[A-Za-z0-9_-]+$/',(string)$mid)){
            return "";
        }
        return UTF_ROOT."/app/modules/".$mid."/usualtool.config";
    }
    public static function InstallSql($mid){
        $file=self::ConfigPath($mid);
        if($file==="" || !is_file($file)){
            return "";
        }
        $xml=@file_get_contents($file);
        if(!is_string($xml)){
            return "";
        }
        if(preg_match('/<installsql>\s*<!\[CDATA\[(.*?)\]\]>\s*<\/installsql>/s',$xml,$m)){
            return $m[1];
        }
        if(preg_match('/<installsql>(.*?)<\/installsql>/s',$xml,$m)){
            return html_entity_decode(trim($m[1]),ENT_QUOTES,"UTF-8");
        }
        return "";
    }
    public static function ParseTables($sql){
        $tables=array();
        if(!preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_]+)`?\s*\((.*?)\)\s*ENGINE=/is',$sql,$ms,PREG_SET_ORDER)){
            return $tables;
        }
        foreach($ms as $m){
            $name=(string)$m[1];
            $body=(string)$m[2];
            $fields=array();
            $primary=array();
            if(preg_match_all('/^\s*`([A-Za-z0-9_]+)`\s+([A-Za-z]+(?:\([^)]*\))?)([^,\r\n]*)/mi',$body,$fs,PREG_SET_ORDER)){
                foreach($fs as $f){
                    $field=(string)$f[1];
                    $type=(string)$f[2];
                    $tail=trim((string)$f[3]);
                    $auto=(stripos($tail,"AUTO_INCREMENT")!==false);
                    $notnull=(stripos($tail,"NOT NULL")!==false);
                    $default=null;
                    if(preg_match('/\bDEFAULT\s+([^\s,]+(?:\s+[^\s,]+)*?)(?=\s+(?:COMMENT|NOT|NULL|AUTO_INCREMENT|UNIQUE|PRIMARY|ON\s|CHECK)|$)/i',$tail,$dm)){
                        $default=trim($dm[1]," '\"");
                    }
                    $comment="";
                    if(preg_match('/\bCOMMENT\s+\'((?:[^\']|\'\')*)\'/i',$tail,$cm)){
                        $comment=str_replace("''","'",$cm[1]);
                    }
                    $fields[$field]=array(
                        "field"=>$field,
                        "type"=>$type,
                        "not_null"=>$notnull?1:0,
                        "auto_increment"=>$auto?1:0,
                        "default"=>$default,
                        "comment"=>$comment
                    );
                }
            }
            if(preg_match('/PRIMARY\s+KEY\s*\(([^)]*)\)/i',$body,$pm)){
                foreach(explode(",",$pm[1]) as $pk){
                    $primary[]=trim($pk,"` ");
                }
            }
            $tables[$name]=array("table"=>$name,"primary"=>$primary,"fields"=>$fields);
        }
        return $tables;
    }
    public static function ListModules(){
        $out=array();
        foreach(self::BizModules() as $r){
            $mid=(string)$r["mid"];
            $tables=array_keys(self::ParseTables(self::InstallSql($mid)));
            $out[]=array(
                "mid"=>$mid,
                "name"=>(string)$r["modname"],
                "bid"=>(int)$r["bid"],
                "tables"=>$tables
            );
        }
        return $out;
    }
    public static function FindModule($keyword){
        $key=mb_strtolower(trim((string)$keyword));
        if($key===""){
            return null;
        }
        $modules=self::ListModules();
        foreach($modules as $m){
            if(mb_strtolower($m["mid"])===$key || mb_strtolower($m["name"])===$key){
                return $m;
            }
        }
        foreach($modules as $m){
            if(mb_strpos(mb_strtolower($m["name"]),$key)!==false || mb_strpos(mb_strtolower($m["mid"]),$key)!==false){
                return $m;
            }
        }
        return null;
    }
    public static function DescribeModule($mid){
        $modules=self::ListModules();
        $found=null;
        foreach($modules as $m){
            if($m["mid"]===$mid || $m["name"]===$mid){
                $found=$m;
                break;
            }
        }
        if($found===null){
            return null;
        }
        $tables=self::ParseTables(self::InstallSql($found["mid"]));
        $out=array("mid"=>$found["mid"],"name"=>$found["name"],"tables"=>array());
        foreach($tables as $name=>$t){
            $fields=array();
            foreach($t["fields"] as $f){
                $fields[]=$f;
            }
            $out["tables"][]=array("table"=>$name,"primary"=>$t["primary"],"fields"=>$fields);
        }
        return $out;
    }
    public static function AllowTable($mid,$table){
        $info=self::DescribeModule($mid);
        if($info===null){
            return false;
        }
        if(!preg_match('/^[A-Za-z0-9_]+$/',(string)$table)){
            return false;
        }
        foreach($info["tables"] as $t){
            if($t["table"]===$table){
                return true;
            }
        }
        return false;
    }
    public static function MaskText($s){
        $s=(string)$s;
        if($s===""){ return $s; }
        $s=preg_replace('/(?<!\d)1[3-9]\d{9}(?!\d)/','138****0000',$s);
        $s=preg_replace('/([A-Za-z0-9._%+-]+)@([A-Za-z0-9.-]+\.[A-Za-z]{2,})/','u***@$2',$s);
        $s=preg_replace('/\b(\d{1,3}\.\d{1,3})\.\d{1,3}\.\d{1,3}\b/','$1.*.*',$s);
        $s=preg_replace('/\b\d{15,18}\b/','1101**********1234',$s);
        return $s;
    }
    public static function MaskValue($field,$value,$table=""){
        if(!is_scalar($value) || $value===null){ return $value; }
        $f=strtolower((string)$field);
        if(strpos($f,".")!==false){ $f=substr($f,strrpos($f,".")+1); }
        $s=(string)$value;
        if($s==="" || strtoupper($s)==="NULL"){ return $s; }
        if(preg_match('/(password|passwd|pwd|secret|token|密码)/',$f)){
            return "***";
        }
        if(preg_match('/(idcard|id_card|identity|cardno|身份证)/',$f)){
            return strlen($s)>8 ? substr($s,0,4).str_repeat("*",strlen($s)-8).substr($s,-4) : "***";
        }
        if(preg_match('/(bankcard|bank_card|cardnum|银行卡)/',$f)){
            return strlen($s)>8 ? substr($s,0,4).str_repeat("*",strlen($s)-8).substr($s,-4) : "***";
        }
        if(preg_match('/(phone|mobile|^tel|tel_|_tel|手机|电话)/',$f)){
            if(preg_match('/^1[3-9]\d{9}$/',$s)){
                return substr($s,0,3)."****".substr($s,7);
            }
            $digits=preg_replace('/\D/','',$s);
            return strlen($digits)>=7 ? preg_replace('/\d(?=\d{4}\D*$)/','*',$s) : "***";
        }
        if(preg_match('/(email|mail|邮箱)/',$f) && strpos($s,"@")!==false){
            $p=explode("@",$s,2);
            $u=$p[0];
            return mb_substr($u,0,mb_strlen($u)>2?2:1)."***@".$p[1];
        }
        if(preg_match('/(^ip$|_ip$|ipaddr|ipaddress|ip_address)/',$f) && filter_var($s,FILTER_VALIDATE_IP)){
            $parts=explode(".",$s);
            return count($parts)===4 ? $parts[0].".".$parts[1].".*.*" : "***";
        }
        if(preg_match('/(realname|fullname|full_name|true_name|truename|username|nickname|姓名|联系人|contact)/',$f) || ($f==="name" && preg_match('/(member|user|gbook|guest|message|order)/i',$table))){
            $len=mb_strlen($s);
            if($len<=1){ return "*"; }
            if($len<=3){ return mb_substr($s,0,1).str_repeat("*",$len-1); }
            return mb_substr($s,0,1)."***".mb_substr($s,-1);
        }
        if(preg_match('/(address|addr|地址)/',$f)){
            return mb_strlen($s)>6 ? mb_substr($s,0,6)."***" : "***";
        }
        return $s;
    }
    public static function ToolDefs(){
        return self::ToolSchema(array(
            array(
                "name"=>"list_modules",
                "description"=>"列出应用所有可用的业务模块（如文章、商品、视频、留言板等）及其表名。当用户要对某个模块的内容进行发布、添加、管理，但不确定模块标识时使用。返回 mid（模块标识）和 tables（该模块的数据表）。",
                "parameters"=>array(
                    "type"=>"object",
                    "properties"=>new \stdClass(),
                    "additionalProperties"=>false
                )
            ),
            array(
                "name"=>"describe_module",
                "description"=>"查看某个模块的数据表结构，包括每个字段名、类型、是否必填、默认值、字段注释。在向模块写入数据前必须先调用本工具了解表结构，以便正确填写字段。参数 module 传 list_modules 返回的 mid 或模块中文名。",
                "parameters"=>array(
                    "type"=>"object",
                    "properties"=>array(
                        "module"=>array("type"=>"string","description"=>"模块标识 mid 或模块中文名，如 article 或 文章")
                    ),
                    "required"=>array("module"),
                    "additionalProperties"=>false
                )
            ),
            array(
                "name"=>"insert_record",
                "description"=>"向指定模块的数据表插入一条记录。用于发布文章、添加商品、发布视频、留言等一切「新增内容」的需求。必须先调用 describe_module 了解表结构。data 为字段名到值的对象，只需给出用户明确要求或有明确含义的字段；id、addtime、lang 等会自动补全。写入成功后立即根据返回结果生成最终回答，不要再次调用任何工具确认或查询。",
                "parameters"=>array(
                    "type"=>"object",
                    "properties"=>array(
                        "module"=>array("type"=>"string","description"=>"模块标识 mid 或模块中文名"),
                        "table"=>array("type"=>"string","description"=>"要写入的表名，必须是 describe_module 返回的 tables 中的表名"),
                        "data"=>array("type"=>"object","description"=>"字段名到值的对象，字段名必须来自该表结构；值为字符串或数字")
                    ),
                    "required"=>array("module","table","data"),
                    "additionalProperties"=>false
                )
            ),
            array(
                "name"=>"query_records",
                "description"=>"查询指定模块数据表的内容。用于查询已有文章/商品、查分类ID、核对数据是否已存在等。必须先调用 describe_module 了解表结构。",
                "parameters"=>array(
                    "type"=>"object",
                    "properties"=>array(
                        "module"=>array("type"=>"string","description"=>"模块标识 mid 或模块中文名"),
                        "table"=>array("type"=>"string","description"=>"要查询的表名，必须是 describe_module 返回的 tables 中的表名"),
                        "fields"=>array("type"=>"string","description"=>"查询字段，默认 *，如 id,title"),
                        "where"=>array("type"=>"string","description"=>"查询条件（不含 where 关键字），如 catid=9 或 title like '%测试%'，可为空"),
                        "order"=>array("type"=>"string","description"=>"排序，如 id desc，可为空"),
                        "limit"=>array("type"=>"integer","description"=>"返回条数，默认10，最多50")
                    ),
                    "required"=>array("module","table"),
                    "additionalProperties"=>false
                )
            ),
            array(
                "name"=>"run_ut_cli",
                "description"=>"执行 UT 框架自带的 php usualtool 命令。command 只传子命令参数，不要带 php usualtool 前缀（例如传 cache rebuild，不要传 php usualtool cache rebuild）。完整命令清单：help 命令帮助、key 验证UT令牌、version 框架版本号、print [param] 打印参数、task 执行任务、module [name] 创建模块、plugin [name] 创建插件、install module [name]-[1/2/3] 安装模块、install plugin [name]-[1/2/3] 安装插件、install template [name]-[1/2/3] [front/admin] 安装整站模板、install app [name]-[1/2/3] 安装小程序、install develop 安装可视包、cache rebuild 重建整站缓存、cache rebuild --mod=[xxx] 重建指定模块缓存、cache rebuild --dry 预演只编译、cache help 缓存帮助、ai [model] 配置AI模型、swoole [name] [host] [port] swoole协程、kafka [host] [topic] kafka命令、workerman [start/reload/stop/restart] [host] workerman命令、test [name] [1/2] 生成测试骨架。自然语言转命令规则：用户说「安装文章模块」就执行 install module article -1；「安装XX插件」就执行 install plugin 标识 -1；「安装整站模板XX」就执行 install template 标识 -1 front；「重建缓存」就执行 cache rebuild；「查看版本」就执行 version；「验证令牌」就执行 key。常见模块标识：文章=article、商品=goods、视频=video、会员=member、图集=atlas、留言板=guestbook、下载=download、单页=page。不确定标识时先执行 help 或调用 list_modules 确认，不要猜。ai 命令与 swoole/kafka/workerman 常驻服务不适合在工具中执行，工具会返回提示。",
                "parameters"=>array(
                    "type"=>"object",
                    "properties"=>array(
                        "command"=>array("type"=>"string","description"=>"UT 子命令参数，如 cache rebuild、version、key、install module article -1")
                    ),
                    "required"=>array("command"),
                    "additionalProperties"=>false
                )
            )
        ));
    }
    private static function ToolResolveTable($key,$table){
        $m=self::FindModule($key);
        if($m===null){
            return array(null,null,"未找到模块：".$key."，请先用 list_modules 查看可用模块");
        }
        $table=(string)$table;
        if(!self::AllowTable($m["mid"],$table)){
            return array(null,null,"表 ".$table." 不属于模块 ".$m["name"]."，请先用 describe_module 查看该模块的表");
        }
        return array($m,$table,"");
    }
    private static function ToolFieldMap($mid,$table){
        $info=self::DescribeModule($mid);
        if($info===null){
            return array();
        }
        foreach($info["tables"] as $t){
            if($t["table"]===$table){
                $map=array();
                foreach($t["fields"] as $f){
                    $map[$f["field"]]=$f;
                }
                return $map;
            }
        }
        return array();
    }
    private static function ToolDo_list_modules(){
        return json_encode(array("modules"=>self::ListModules()),JSON_UNESCAPED_UNICODE);
    }
    private static function ToolDo_describe_module($args){
        $key=trim((string)($args["module"]??""));
        $m=self::FindModule($key);
        if($m===null){
            return "未找到模块：".$key."，请先用 list_modules 查看可用模块";
        }
        $info=self::DescribeModule($m["mid"]);
        if($info===null){
            return "模块 ".$m["name"]." 没有可用的表结构";
        }
        foreach($info["tables"] as &$t){
            foreach($t["fields"] as &$f){
                if($f["default"]!==null && $f["default"]!==""){
                    $f["default"]=self::MaskValue((string)$f["field"],$f["default"],(string)$t["table"]);
                }
                if($f["comment"]!==""){
                    $f["comment"]=self::MaskText($f["comment"]);
                }
            }
            unset($f);
        }
        unset($t);
        return json_encode($info,JSON_UNESCAPED_UNICODE);
    }
    private static function ToolDo_insert_record($args){
        list($m,$table,$err)=self::ToolResolveTable($args["module"]??"",$args["table"]??"");
        if($err!==""){
            return "写入失败：".$err;
        }
        $data=isset($args["data"])?$args["data"]:array();
        if(!is_array($data) || empty($data)){
            return "写入失败：data 不能为空";
        }
        $fields=self::ToolFieldMap($m["mid"],$table);
        if(empty($fields)){
            return "写入失败：无法解析表结构";
        }
        $row=array();
        foreach($data as $k=>$v){
            $k=(string)$k;
            if(!isset($fields[$k]) || !empty($fields[$k]["auto_increment"]) || is_array($v) || is_object($v)){
                continue;
            }
            $row[$k]=HtmlFilter::Sanitize((string)$v);
        }
        if(isset($fields["addtime"]) && !isset($row["addtime"])){
            $row["addtime"]=date("Y-m-d H:i:s");
        }
        if(isset($fields["lang"]) && !isset($row["lang"])){
            $row["lang"]="zh";
        }
        if(empty($row)){
            return "写入失败：没有可写入的字段";
        }
        $id=Data::InsertData($table,$row);
        if(!$id){
            return "写入失败：数据库写入失败，请检查必填字段是否都已提供";
        }
        $echo=array();
        foreach($row as $k=>$v){
            $echo[$k]=self::MaskValue((string)$k,$v,$table);
        }
        return "写入成功：表=".$table."，ID=".(is_numeric($id)?$id:"未知")."，字段=".json_encode($echo,JSON_UNESCAPED_UNICODE);
    }
    private static function ToolDo_query_records($args){
        list($m,$table,$err)=self::ToolResolveTable($args["module"]??"",$args["table"]??"");
        if($err!==""){
            return "查询失败：".$err;
        }
        $fields=self::ToolFieldMap($m["mid"],$table);
        if(empty($fields)){
            return "查询失败：无法解析表结构";
        }
        $select=trim((string)($args["fields"]??"*"));
        if($select===""){ $select="*"; }
        if($select!=="*"){
            $cols=array();
            foreach(explode(",",$select) as $col){
                $col=trim($col,"` ");
                if(isset($fields[$col])){
                    $cols[]=$col;
                }
            }
            $select=empty($cols)?"*":implode(",",$cols);
        }
        $where=trim((string)($args["where"]??""));
        $where=str_ireplace(array(";","--","/*","*/"," union "," into outfile "),"",$where);
        $order=trim((string)($args["order"]??""));
        if($order!=="" && !preg_match('/^[A-Za-z0-9_]+(?:\s+(?:asc|desc))?(?:\s*,\s*[A-Za-z0-9_]+(?:\s+(?:asc|desc))?)*$/i',$order)){
            $order="";
        }
        $limit=min(50,max(1,intval($args["limit"]??10)));
        $res=Data::QueryData($table,$select,$where,$order,$limit);
        $list=is_array($res)?($res["querydata"]??array()):array();
        foreach($list as &$row){
            if(is_array($row)){
                foreach($row as $key=>$val){
                    $row[$key]=self::MaskValue((string)$key,$val,$table);
                }
            }
        }
        unset($row);
        $total=is_array($res)?($res["querynum"]??count($list)):count($list);
        return json_encode(array("total"=>(int)$total,"list"=>$list),JSON_UNESCAPED_UNICODE);
    }
    private static function ToolDo_run_ut_cli($args){
        $cmd=trim(preg_replace('/\s+/',' ',(string)($args["command"]??"")));
        $cmd=trim(preg_replace('/^php\s+(usualtool\s+)?/i','',$cmd));
        $cmd=str_replace(array('"',"'",'`','$',';','<','>'),'',$cmd);
        if($cmd===""){
            return "命令不能为空，可执行 help 查看全部 UT 命令";
        }
        $head=strtolower((string)strtok($cmd," "));
        if($head==="ai"){
            return "ai 命令会进入交互式对话，无法在工具中执行，请直接在终端运行 php usualtool ai";
        }
        if(in_array($head,array("swoole","kafka","workerman"),true)){
            return "命令 ".$head." 属于常驻服务，会一直运行不返回，请直接在终端执行";
        }
        $root=defined("UTF_ROOT") ? UTF_ROOT : dirname(__DIR__,4);
        $entry=str_replace("\\","/",rtrim($root,"/\\"))."/usualtool";
        if(!is_file($entry)){
            return "未找到 UT 命令入口：".$entry;
        }
        $out=Cli::Execute('php "'.$entry.'" '.$cmd);
        $out=is_string($out)?$out:"";
        $out=preg_replace('/\e\[[0-9;]*[A-Za-z]/','',$out);
        $out=trim($out);
        if($out===""){
            return "命令已执行但无输出：".$cmd;
        }
        if(strlen($out)>12000){
            $out=substr($out,0,12000)."\n...（输出已截断）";
        }
        return "命令：".$cmd."\n".$out;
    }
    public static function ToolExec($name,$args){
        $name=(string)$name;
        $args=is_array($args)?$args:array();
        $method="ToolDo_".$name;
        if(!in_array($name,array("list_modules","describe_module","insert_record","query_records","run_ut_cli"),true) || !method_exists(__CLASS__,$method)){
            return "未知工具：".$name;
        }
        try{
            return call_user_func(array(__CLASS__,$method),$args);
        }catch(\Throwable $e){
            return "工具执行出错：".$e->getMessage();
        }
    }
    public static function ToolChat($messages,$model,$maxRounds=5){
        return self::ToolCall($messages,self::ToolDefs(),array(__CLASS__,"ToolExec"),$model,$maxRounds);
    }
    /**
     * 文生图
     * @param string $prompt
     * @param string $model
     * @param array $options 可选：size、quality、style、n、response_format、user
     * @return array url、b64_json、error
     */
    public static function Image($prompt,$model="",$options=array()){
        $fail=array("url"=>"","b64_json"=>"","items"=>array(),"error"=>"");
        $ai=new UAi(self::RunConfig());
        $json=$ai->Image((string)$prompt,(string)$model,is_array($options)?$options:array());
        if(!is_string($json) || $json===""){
            $fail["error"]="上游返回为空";
            return $fail;
        }
        $data=json_decode($json,true);
        if(!is_array($data)){
            $fail["error"]="上游返回无法解析：".substr($json,0,300);
            return $fail;
        }
        if(isset($data["error"])){
            $e=$data["error"];
            $fail["error"]=is_array($e)?(isset($e["message"])?$e["message"]:json_encode($e,JSON_UNESCAPED_UNICODE)):(string)$e;
            return $fail;
        }
        foreach((array)($data["data"]??array()) as $item){
            if(!is_array($item)){
                continue;
            }
            $url=(string)($item["url"]??"");
            $b64=(string)($item["b64_json"]??"");
            if($url!=="" || $b64!==""){
                $fail["items"][]=array("url"=>$url,"b64_json"=>$b64);
            }
        }
        $first=$fail["items"][0]??array("url"=>"","b64_json"=>"");
        $fail["url"]=(string)($first["url"]??"");
        $fail["b64_json"]=(string)($first["b64_json"]??"");
        if(empty($fail["items"])){
            $fail["error"]="上游未返回图片数据";
        }
        return $fail;
    }
    /**
     * 流式问答
     * @param array $messages 上下文
     * @param string $model
     * @param callable $callback
     * @return void
     */
    public static function Stream($messages,$model,$callback,$options=array()){
        $messages=self::WithIdentity($messages);
        $ai=new UAi(self::RunConfig());
        if(method_exists($ai,"Cli")){
            $ai->Cli(array_values($messages),$model,$callback,"",is_array($options)?$options:array());
            return;
        }
        $res=self::Fetch($messages,$model);
        if($res["error"]!==""){
            call_user_func($callback,"error",$res["error"],array());
        }else{
            if($res["reasoning"]!==""){
                call_user_func($callback,"reasoning",$res["reasoning"],array());
            }
            if($res["content"]!==""){
                call_user_func($callback,"content",$res["content"],array());
            }
        }
        call_user_func($callback,"done","",$res["usage"]);
    }
    /**
     * 输入清洗
     * @param string $line
     * @return string
     */
    public static function Clean($line){
        $clean=preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}\x{FEFF}]/u','',$line);
        if($clean!==null){
            $line=$clean;
        }
        $line=str_replace(array("／","＼","＃"),array("/","\\","#"),$line);
        return trim($line);
    }
    /**
     * 终端编码推断
     * @return string UTF-8 或 GBK
     */
    public static function TtyEncoding(){
        $force=strtolower(trim((string)getenv("UT_AI_ENCODING")));
        if($force==="utf8" || $force==="utf-8"){
            return "UTF-8";
        }
        if($force==="gbk" || $force==="gb2312" || $force==="cp936"){
            return "GBK";
        }
        if(stripos(PHP_OS,"WIN")===0){
            return "GBK";
        }
        return "UTF-8";
    }
    /**
     * 可安全转码的字节长度
     * @param string $s
     * @return int
     */
    public static function SafeLen($s){
        $len=strlen($s);
        for($i=1;$i<=4 && $i<=$len;$i++){
            $b=ord($s[$len-$i]);
            if(($b & 0xC0)===0x80){
                continue;
            }
            $need=$b<0x80?1:(($b<0xE0)?2:(($b<0xF0)?3:4));
            return $need>$i?($len-$i):$len;
        }
        return $len;
    }
    /**
     * 终端编码适配
     * @return array
     */
    public static function Tty(){
        self::$tty=self::TtyEncoding();
        self::$pending="";
        if(stripos(PHP_OS,"WIN")===0 && self::$tty==="GBK" && function_exists("shell_exec")){
            @shell_exec("chcp 936 >nul 2>&1");
        }
        $fix=function($text){
            if($text===""){
                return $text;
            }
            if(function_exists("mb_check_encoding") && mb_check_encoding($text,"UTF-8")){
                return $text;
            }
            if(function_exists("mb_convert_encoding")){
                return mb_convert_encoding($text,"UTF-8","GBK");
            }
            if(function_exists("iconv")){
                return @iconv("GBK","UTF-8//IGNORE",$text);
            }
            return $text;
        };
        $echo=function($text){
            if(self::$tty==="UTF-8"){
                echo $text;
            }else{
                $text=self::$pending.$text;
                self::$pending="";
                $safe=self::SafeLen($text);
                if($safe<strlen($text)){
                    self::$pending=substr($text,$safe);
                    $text=substr($text,0,$safe);
                }
                if($text!==""){
                    echo function_exists("mb_convert_encoding")?mb_convert_encoding($text,"GBK","UTF-8"):$text;
                }
            }
            if(ob_get_level()>0){
                @ob_flush();
            }
            @flush();
        };
        return array($fix,$echo);
    }
    /**
     * 内置命令
     * @param string $line 用户输入原文
     * @param array $config 配置数组
     * @param array $messages 上下文（/new 时清空，按引用修改）
     * @param string $model 当前模型（/model 时切换，按引用修改）
     * @param array $tokens token统计（/new 时重置，按引用修改）
     * @param callable $echo 输出函数
     * @return bool
     */
    public static function Command($line,$config,&$messages,&$model,&$tokens,$echo){
        $lower=strtolower($line);
        if($lower==="/help"){
            $echo("/new 清空上下文  /model [名称] 查看或临时切换模型  /enc [编码] 查看或切换输出编码\r\n");
            $echo("/system [文本] 查看或临时设置提示词  /usage 查看token用量  /exit 退出\r\n");
            $echo("永久更换默认模型：退出后执行 php usualtool ai 模型名\r\n");
            $echo("永久设置提示词：在 .env 中配置 SYSTEM_PROMPT\r\n");
            return true;
        }
        if($lower==="/enc" || strpos($lower,"/enc ")===0){
            $arg=strtolower(trim(substr($line,4)));
            if($arg===""){
                $echo("输出编码：".self::$tty."\r\n");
                $echo("中文乱码时：/enc utf8 或 /enc gbk 切换，/enc auto 按系统重新判定\r\n");
            }elseif(in_array($arg,array("utf8","utf-8","u"))){
                self::$tty="UTF-8";
                $echo("输出编码已设为 UTF-8\r\n");
            }elseif(in_array($arg,array("gbk","gb2312","cp936","g"))){
                self::$tty="GBK";
                $echo("输出编码已设为 GBK\r\n");
            }elseif($arg==="auto"){
                self::$tty=self::TtyEncoding();
                $echo("输出编码：重新判定 -> ".self::$tty."\r\n");
            }else{
                $echo("用法：/enc 查看，/enc utf8，/enc gbk，/enc auto\r\n");
            }
            return true;
        }
        if($lower==="/new"){
            $messages=array();
            $tokens=array("prompt"=>0,"completion"=>0);
            $echo("上下文已清空\r\n");
            return true;
        }
        if($lower==="/usage"){
            $echo("累计tokens：输入".$tokens["prompt"]."，输出".$tokens["completion"]."，上下文消息数".count($messages)."\r\n");
            return true;
        }
        if($lower==="/model" || strpos($lower,"/model ")===0){
            $target=trim(substr($line,6));
            if($target===""){
                $echo("当前模型：".$model."\r\n");
                $echo("默认模型(INDEX_MODEL)：".($config["index_model"]!==""?$config["index_model"]:"未设置")."\r\n");
                $echo("白名单：".implode(", ",$config["allowed_models"])."\r\n");
            }elseif(in_array($target,$config["allowed_models"])){
                $model=$target;
                $echo("已切换模型：".$model."（仅本次会话）\r\n");
            }else{
                $echo("不支持的模型：".$target."\r\n白名单：".implode(", ",$config["allowed_models"])."\r\n");
                $echo("如需新增，退出后执行 php usualtool ai ".$target."（会自动加入ALLOWED_MODELS）\r\n");
            }
            return true;
        }
        if($lower==="/system" || strpos($lower,"/system ")===0){
            $arg=trim(substr($line,7));
            $conf=isset($config["system_prompt"])?(string)$config["system_prompt"]:"";
            $show=function($text) use ($echo){
                $echo("  ".str_replace(array("\r\n","\n"),"\r\n  ",$text)."\r\n");
            };
            if($arg===""){
                $now=self::$prompt!==null?self::$prompt:$conf;
                if($now===""){
                    $echo("当前没有提示词（配置项 SYSTEM_PROMPT 为空）\r\n");
                }else{
                    $echo("当前提示词（".(self::$prompt!==null?"本会话临时":"配置项 SYSTEM_PROMPT")."）：\r\n");
                    $show($now);
                }
                $echo("用法：/system 查看，/system 文本 临时设置，/system clear 本会话禁用，/system reset 恢复配置\r\n");
            }elseif(strtolower($arg)==="clear"){
                self::$prompt="";
                $echo("本会话已禁用提示词\r\n");
            }elseif(strtolower($arg)==="reset"){
                self::$prompt=null;
                $echo("已恢复使用配置项 SYSTEM_PROMPT\r\n");
            }else{
                self::$prompt=$arg;
                $echo("本会话提示词已设置（仅本次会话生效）：\r\n");
                $show($arg);
            }
            return true;
        }
        return false;
    }
    /**
     * 一轮问答
     * @param array $messages 上下文
     * @param string $model
     * @param array $tokens token统计（按引用累加）
     * @param callable $echo 输出函数
     * @return string
     */
    public static function ToolStream($messages,$model,$onEvent,$maxRounds=5,&$tokens=null){
        $ctx=is_array($messages)?array_values($messages):array();
        $tools=self::ToolDefs();
        $reply="";
        for($round=1;$round<=(int)$maxRounds;$round++){
            $roundContent="";
            $roundToolCalls=array();
            $failed=false;
            $thinking=false;
            if(is_callable($onEvent)){$onEvent("round_start","");}
            self::Stream(
                $ctx,
                $model,
                function($type,$text,$usage)use(&$roundContent,&$roundToolCalls,&$failed,&$thinking,&$tokens,$onEvent){
                    if($type==="content"){
                        $roundContent.=(string)$text;
                        if(is_callable($onEvent)){$onEvent("content",(string)$text);}
                    }elseif($type==="reasoning"){
                        if(!$thinking){
                            $thinking=true;
                            if(is_callable($onEvent)){$onEvent("thinking","");}
                        }
                    }elseif($type==="error"){
                        $failed=true;
                        if(is_callable($onEvent)){$onEvent("error",(string)$text);}
                    }elseif($type==="tool_calls"){
                        $decoded=json_decode((string)$text,true);
                        $roundToolCalls=is_array($decoded)?$decoded:array();
                    }elseif($type==="done"){
                        if(is_array($usage)&&!empty($usage) && is_array($tokens)){
                            $tokens["prompt"]+=(int)($usage["prompt_tokens"]??0);
                            $tokens["completion"]+=(int)($usage["completion_tokens"]??0);
                        }
                    }
                },
                array("tools"=>$tools,"tool_choice"=>"auto")
            );
            if($failed){break;}
            if(empty($roundToolCalls)){
                $reply=$roundContent;
                break;
            }
            if(is_callable($onEvent)){$onEvent("busy","");}
            $ctx[]=array("role"=>"assistant","content"=>$roundContent,"tool_calls"=>$roundToolCalls);
            foreach($roundToolCalls as $tc){
                $id=(string)($tc["id"]??"");
                $fn=isset($tc["function"])&&is_array($tc["function"])?$tc["function"]:array();
                $name=(string)($fn["name"]??"");
                $args=json_decode((string)($fn["arguments"]??""),true);
                $args=is_array($args)?$args:array();
                $result=self::ToolExec($name,$args);
                if(!is_string($result)){$result=json_encode($result,JSON_UNESCAPED_UNICODE);}
                $ctx[]=array("role"=>"tool","tool_call_id"=>$id,"content"=>$result);
            }
        }
        return $reply;
    }
    public static function Ask($messages,$model,&$tokens,$echo){
        $reply="";
        $hinted=false;
        $carry="";
        $fence=false;
        $echo("AI> ");
        $reply=self::ToolStream(
            $messages,
            $model,
            function($event,$payload)use($echo,&$hinted,&$carry,&$fence){
                if($event==="round_start"){
                    if(!$hinted){
                        $echo("\033[90m思考中...\033[0m");
                        $hinted=true;
                    }
                }elseif($event==="content"){
                    if($hinted){$echo("\033[2K\r");$hinted=false;}
                    $carry.=(string)$payload;
                    $pos=strrpos($carry,"\n");
                    if($pos!==false){
                        $echo(self::MdTty(substr($carry,0,$pos+1),$fence));
                        $carry=substr($carry,$pos+1);
                    }elseif(preg_match('/[*#`>|~]/',$carry)===0){
                        $echo(self::MdTty($carry,$fence));
                        $carry="";
                    }
                }elseif($event==="error"){
                    if($hinted){$echo("\r\n");$hinted=false;}
                    $echo((string)$payload);
                }
            },
            5,
            $tokens
        );
        if($carry!==""){
            $echo(self::MdTty($carry,$fence));
            $carry="";
        }
        if($hinted){$echo("\033[2K\r");}
        self::FlushTty();
        $echo("\r\n");
        return $reply!==""?$reply:"";
    }
    public static function MdTty($text,&$fence){
        $fence=(bool)$fence;
        $lines=preg_split('/\r\n|\r|\n/',(string)$text);
        $total=count($lines);
        $out="";
        foreach($lines as $i=>$line){
            $nl=($i<$total-1)?"\n":"";
            if(preg_match('/^\s*```/',$line)){
                $fence=!$fence;
                $out.="\033[90m".str_repeat("─",28)."\033[0m".$nl;
                continue;
            }
            if($fence){
                $out.="\033[90m  ".$line."\033[0m".$nl;
                continue;
            }
            if(preg_match('/^(#{1,6})\s+(.*)$/',$line,$m)){
                $out.="\033[1m\033[36m".$m[2]."\033[0m".$nl;
                continue;
            }
            if(preg_match('/^\s*[-*+]\s+(.*)$/',$line,$m)){
                $out.="  • ".self::MdInline($m[1]).$nl;
                continue;
            }
            if(preg_match('/^\s*\d+\.\s+(.*)$/',$line,$m)){
                $out.="  ".self::MdInline($line).$nl;
                continue;
            }
            if(preg_match('/^\s*(---+|\*\*\*+|___+)\s*$/',$line)){
                $out.="\033[90m".str_repeat("─",28)."\033[0m".$nl;
                continue;
            }
            if(preg_match('/^\s*>\s?(.*)$/',$line,$m)){
                $out.="\033[90m│ ".self::MdInline($m[1])."\033[0m".$nl;
                continue;
            }
            $out.=self::MdInline($line).$nl;
        }
        return $out;
    }
    private static function MdInline($s){
        $s=preg_replace('/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/','$1 ('."\033[90m".'$2'."\033[0m".')',(string)$s);
        $s=preg_replace('/`([^`]+)`/',"\033[33m".'$1'."\033[0m",$s);
        $s=preg_replace('/\*\*(.+?)\*\*/s',"\033[1m".'$1'."\033[0m",$s);
        $s=preg_replace('/(?<!\*)\*([^*\s][^*]*?)\*(?!\*)/',"\033[3m".'$1'."\033[0m",$s);
        return $s;
    }
    /**
     * 刷出输出转码残留的尾字节
     * @return void
     */
    public static function FlushTty(){
        if(self::$pending===""){
            return;
        }
        $text=self::$pending;
        self::$pending="";
        if(self::$tty==="UTF-8"){
            echo $text;
        }else{
            echo function_exists("mb_convert_encoding")?mb_convert_encoding($text,"GBK","UTF-8"):$text;
        }
    }
}