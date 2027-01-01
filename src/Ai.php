<?php
namespace usualtool\Lib;
use usualtool\Lib\Data;
use usualtool\Ai\Ai as UAi;
use usualtool\Lib\HtmlFilter;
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
    public static $toolUsed=false;
    public static $prompt=null;
    public static $chatCode="";
    public static $memoryNote=null;
    public static $feedbackSaved=false;
    const IDENTITY="你是 UT 框架底层 AI 能力助手，可以管理基于 UT 开发的应用。当被问及身份、是谁、能做什么时，明确说明这一身份。调用工具前尽量少解释，直接执行；拿到所需结果后尽快给出最终回答，避免多余的反复调用。";
    private static function TimeNote(){
        return "今天的日期时间请以".date("Y-m-d H:i:s",time())."为准。";
    }
    public static function Identity(){
        $config=self::RunConfig();
        $prompt=(string)($config["system_prompt"]??"");
        return ($prompt!==""?$prompt:self::IDENTITY).self::TimeNote().self::MemoryNote();
    }
    public static function WithIdentity($messages){
        $messages=is_array($messages)?array_values($messages):array();
        $context="";
        for($i=count($messages)-1;$i>=0;$i--){
            if(is_array($messages[$i]) && ($messages[$i]["role"]??"")==="user"){
                $context=(string)($messages[$i]["content"]??"");
                break;
            }
        }
        foreach($messages as $i=>$m){
            if(is_array($m) && isset($m["role"]) && $m["role"]==="system"){
                $content=(string)($m["content"]??"");
                if(strpos($content,"今天的日期时间请以")!==false){
                    return $messages;
                }
                $messages[$i]["content"]=$content."\n\n".self::TimeNote().self::MemoryNote($context);
                return $messages;
            }
        }
        array_unshift($messages,array("role"=>"system","content"=>self::Identity()));
        return $messages;
    }
    /**
     * 长期记忆表存在性
     * @return bool
     */
    private static function MemoryTable(){
        static $ready=null;
        if($ready!==null){
            return $ready;
        }
        try{
            $ready=Data::ModTable("cms_ai_memory")?true:false;
        }catch(\Throwable $e){
            $ready=false;
        }
        return $ready;
    }
    /**
     * 读取经验教训注入段
     * @param string $context 当前请求的最后一条用户输入
     * @return string
     */
    public static function MemoryNote($context=""){
        if(self::$memoryNote===null){
            $lines=array();
            try{
                if(self::MemoryTable()){
                    $rows=Data::QueryData("cms_ai_memory","content,kind,hits","state=1","hits desc,id desc","0,200");
                    $list=is_array($rows)?($rows["querydata"]??array()):array();
                    $picked=self::MemoryPick($list,(string)$context);
                    foreach($picked as $p){
                        $lines[]="- ".$p[0];
                    }
                }
            }catch(\Throwable $e){
                $lines=array();
            }
            self::$memoryNote=$lines===array()?"":"\n\n已知经验教训（执行时参考，避免重复犯错）：\n".implode("\n",$lines);
        }
        return self::$memoryNote;
    }
    /**
     * 从记忆候选中挑条目
     * @param array $list 记忆行数组
     * @param string $context 上下文
     * @return array
     */
    private static function MemoryPick($list,$context){
        $clean=array();
        foreach((array)$list as $r){
            $c=trim((string)($r["content"]??""));
            if($c!==""){
                $clean[]=array("content"=>$c,"hits"=>(int)($r["hits"]??0));
            }
        }
        if(empty($clean)){
            return array();
        }
        $keys=self::MemoryKeys($context);
        if(empty($keys)){
            return array();
        }
        $scored=array();
        foreach($clean as $row){
            $score=0;
            foreach($keys as $k){
                if(mb_stripos($row["content"],$k)!==false){
                    $score++;
                }
            }
            if($score>0){
                $scored[]=array("content"=>$row["content"],"score"=>$score,"hits"=>$row["hits"]);
            }
        }
        usort($scored,function($a,$b){
            if($a["score"]!==$b["score"]){return $b["score"]-$a["score"];}
            return $b["hits"]-$a["hits"];
        });
        $picked=array();
        foreach($scored as $row){
            if(count($picked)>=5){break;}
            $picked[]=$row["content"];
        }
        return $picked;
    }
    /**
     * 从上下文提取匹配关键词
     * @param string $context
     * @return array
     */
    private static function MemoryKeys($context){
        $context=trim((string)$context);
        if(mb_strlen($context)<2){
            return array();
        }
        $stop=array("我们","你们","他们","自己","什么","怎么","这个","那个","一个","一下","可以","需要","帮我","请你","麻烦","现在","时候","就是","还是","已经","然后","但是","如果","因为","所以","这样","那样","其实","真的","可能","应该","没有","不要","不是","不行","不了","的话","一些","一下","这种","那种","最好","尽量","尽量","尽量");
        $keys=array();
        if(preg_match_all('/[a-zA-Z0-9_]{2,20}/u',$context,$m)){
            foreach($m[0] as $t){
                $t=strtolower($t);
                if(!in_array($t,$keys,true)){
                    $keys[]=$t;
                }
            }
        }
        if(preg_match_all('/[\x{4e00}-\x{9fa5}]{2,}/u',$context,$m)){
            foreach($m[0] as $seg){
                $len=mb_strlen($seg);
                for($n=2;$n<=3;$n++){
                    for($i=0;$i+$n<=$len;$i++){
                        $t=mb_substr($seg,$i,$n);
                        if(in_array($t,$stop,true)||in_array($t,$keys,true)){
                            continue;
                        }
                        $keys[]=$t;
                    }
                }
            }
        }
        return array_slice($keys,0,12);
    }
    /**
     * 保存经验
     * @param array $items [{kind,content}]
     * @param string $source 来源 chat_code 或 task
     * @return bool
     */
    public static function MemorySave($items,$source=""){
        try{
            if(!self::MemoryTable()||empty($items)||!is_array($items)){
                return false;
            }
            $now=date("Y-m-d H:i:s");
            $saved=false;
            foreach((array)$items as $it){
                if(!is_array($it)){continue;}
                $kind=in_array((string)($it["kind"]??"lesson"),array("mistake","lesson","preference"),true)?(string)$it["kind"]:"lesson";
                $content=mb_substr(trim((string)($it["content"]??"")),0,200);
                if($content===""){continue;}
                $row=Data::QueryData("cms_ai_memory","id,hits","content=? and state=1","","",array($content));
                $list=is_array($row)?($row["querydata"]??array()):array();
                if(!empty($list)){
                    Data::RunYu("update cms_ai_memory set hits=hits+1,lasttime=? where id=?",array($now,(int)$list[0]["id"]));
                }else{
                    Data::InsertData("cms_ai_memory",array("kind"=>"?","content"=>"?","source"=>"?","hits"=>"?","state"=>"?","addtime"=>"?","lasttime"=>"?"),array($kind,$content,(string)$source,1,1,$now,$now));
                }
                $saved=true;
            }
            return $saved;
        }catch(\Throwable $e){
            return false;
        }
    }
    /**
     * 蒸馏器
     * @param array $ctx 消息上下文
     * @param bool $failed 本轮是否最终失败
     * @return bool
     */
    public static function MemoryDistill($ctx,$failed=false,$note=""){
        try{
            $model=(string)(self::RunConfig()["index_model"]??"");
            if($model===""){return false;}
            $tail=array();
            foreach(array_slice((array)$ctx,-10) as $m){
                if(!is_array($m)||!isset($m["role"])){continue;}
                $c=(string)($m["content"]??"");
                if($m["role"]==="tool"){
                    $tail[]="工具返回：".mb_substr($c,0,150);
                }elseif($m["role"]==="assistant" && $c!==""){
                    $tail[]="模型输出：".mb_substr($c,0,150);
                }elseif($m["role"]==="user"){
                    $tail[]="用户指令：".mb_substr($c,0,120);
                }
            }
            if(empty($tail)){return false;}
            $sys="你是AI执行复盘员。以下是最近一次任务执行的消息片段。提炼最多3条简短可复用经验（每条不超过60字），失败教训优先于成功经验，用泛化表述（不要写具体会话细节）。只返回JSON数组，如 [{\"kind\":\"mistake\",\"content\":\"...\"}]，kind 取 mistake/lesson/preference；无可提炼返回 []。";
            $res=self::Fetch(array(
                array("role"=>"system","content"=>$sys),
                array("role"=>"user","content"=>"执行片段：\n".implode("\n",$tail).($failed?"\n\n注意：本次执行最终失败。":"").($note!==""?"\n\n".$note:""))
            ),$model);
            if(!is_array($res)||($res["error"]??"")!==""){return false;}
            $data=json_decode((string)($res["content"]??""),true);
            if(!is_array($data)||empty($data)){return false;}
            return self::MemorySave($data,(string)self::$chatCode);
        }catch(\Throwable $e){
            return false;
        }
    }
    /**
     * 蒸馏记忆
     * @param array $messages 本轮完整消息
     * @return bool
     */
    public static function FeedbackCapture($messages){
        try{
            if(self::$feedbackSaved){
                return false;
            }
            $user="";
            $prev="";
            $list=is_array($messages)?$messages:array();
            for($i=count($list)-1;$i>=0;$i--){
                $m=$list[$i];
                if(!is_array($m)||!isset($m["role"])){continue;}
                if($user==="" && $m["role"]==="user"){
                    $user=trim((string)($m["content"]??""));
                }elseif($user!=="" && $prev==="" && $m["role"]==="assistant"){
                    $prev=trim((string)($m["content"]??""));
                    break;
                }
            }
            if($user===""){
                return false;
            }
            $env=self::EnvAll();
            $kw=(string)($env["AI_FEEDBACK_KEYWORDS"]??"");
            $keywords=$kw!==""?array_values(array_filter(array_map("trim",explode(",",$kw)),'strlen')):array("错了","不对","不是这样","应该是","搞错了");
            $hit=false;
            foreach($keywords as $k){
                if($k!=="" && mb_strpos($user,$k)!==false){
                    $hit=true;
                    break;
                }
            }
            if(!$hit){
                return false;
            }
            $ctx=array(array("role"=>"user","content"=>"用户纠正：".$user.($prev!==""?"\n被纠正的AI回答：".mb_substr($prev,0,300):"")));
            return self::MemoryDistill($ctx,false,"这是用户对AI上一轮回答的纠错，请提炼为可复用教训（kind 用 mistake 或 preference）");
        }catch(\Throwable $e){
            return false;
        }
    }
    /**
     * 反思器：任务失败后诊断根因并给出换思路的修正策略
     * @param array $ctx 消息上下文
     * @param string $reason 失败原因
     * @param string $model 模型
     * @return array{diagnosis:string,strategy:string,retry:bool}
     */
    private static function ReflectPass($ctx,$reason,$model){
        $fail=array("diagnosis"=>"","strategy"=>"","retry"=>false);
        try{
            $tail=array();
            foreach(array_slice((array)$ctx,-12) as $m){
                if(!is_array($m)||!isset($m["role"])){continue;}
                $c=trim((string)($m["content"]??""));
                if($c===""){continue;}
                $tail[]="[".$m["role"]."] ".mb_substr($c,0,200);
            }
            if(empty($tail)){return $fail;}
            $sys="你是AI任务复盘员。一次基于工具调用的任务执行失败了，请诊断根因并给出换思路的修正策略。只返回JSON：{\"diagnosis\":\"根因（60字内）\",\"strategy\":\"修正策略（120字内，必须换一种做法而非原样重试）\",\"retry\":true或false}。若判断为上游服务故障等环境问题，retry=false。";
            $res=self::Fetch(array(
                array("role"=>"system","content"=>$sys),
                array("role"=>"user","content"=>"失败原因：".$reason."\n\n执行片段：\n".implode("\n",$tail))
            ),$model);
            if(!is_array($res)||($res["error"]??"")!==""){return $fail;}
            $data=json_decode((string)($res["content"]??""),true);
            if(!is_array($data)){return $fail;}
            return array(
                "diagnosis"=>(string)($data["diagnosis"]??""),
                "strategy"=>(string)($data["strategy"]??""),
                "retry"=>!empty($data["retry"])
            );
        }catch(\Throwable $e){
            return $fail;
        }
    }
    /**
     * 构造复盘重试消息
     * @param string $diagnosis 根因
     * @param string $strategy 修正策略
     * @param string $reason 原始失败原因
     * @return array
     */
    private static function ReflectMessage($diagnosis,$strategy,$reason){
        return array("role"=>"user","content"=>"[系统复盘] 刚才的执行失败了（".$reason."）。\n根因诊断：".$diagnosis."\n修正策略：".$strategy."\n请按修正策略换一种思路重新执行；如确实无法完成，直接向用户说明原因。");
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
            "image_size"=>$env["IMAGE_SIZE"]??"",
            "tts_base_url"=>$env["TTS_BASE_URL"]??"",
            "tts_api_key"=>$env["TTS_API_KEY"]??"",
            "tts_model"=>$env["TTS_MODEL"]??"",
            "tts_voice"=>$env["TTS_VOICE"]??"",
            "tts_voices"=>$env["TTS_VOICES"]??""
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
     * @param array $options 可选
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
     * 排查错误
     * @param string $log 日志正文
     * @param string $context 可选上下文
     * @return array
     */
    public static function DiagnoseLog($log,$context=""){
        $result=array(
            "level"=>"","severity"=>2,"summary"=>"","cause"=>"","fix"=>"",
            "file"=>"", "line"=>0,"raw"=>"","notice"=>"","error"=>""
        );
        $log=trim((string)$log);
        if($log===""){
            $result["error"]="日志内容为空";
            return $result;
        }
        $result["raw"]=mb_substr($log,0,600);
        $loc=self::LogLocation($log);
        $result["file"]=$loc[0];
        $result["line"]=$loc[1];
        $ask=array(
            array("role"=>"system","content"=>"你是 PHP 生产环境的错误诊断工程师。只输出 JSON，不要输出 Markdown 代码块，不要任何解释性文字。"),
            array("role"=>"user","content"=>implode("\n",array(
                "请诊断下面这条 PHP 错误日志。",
                '只输出 JSON，每个字段都要简短：{"level":"Fatal|Parse|Warning|Notice|Deprecated|Other","severity":1-5,"summary":"发生了什么，不超过30字","cause":"根本原因，不超过60字","fix":"修复方向，不超过120字，不要贴代码"}',
                "severity 取值含义：1=可忽略，2=需关注，3=影响部分功能，4=影响主要功能，5=站点不可用。",
                $context===""?"":"已知上下文：".$context,
                "",
                "日志：",
                mb_substr($log,0,2000)
            )))
        );
        $model=self::Config()["index_model"];
        $answer=self::Fetch($ask,$model,array("reasoning_effort"=>"low"));
        if($answer["error"]!=="" && preg_match('/reasoning|effort|思考|思考模式|low|high|max/i',$answer["error"])===1){
            $answer=self::Fetch($ask,$model);
        }
        if($answer["error"]!==""){
            $result["error"]=$answer["error"];
            return $result;
        }
        list($data,$partial)=self::ParseReply($answer["content"]);
        if(!is_array($data) || (trim((string)($data["summary"]??""))==="" && trim((string)($data["cause"]??""))==="")){
            $result["error"]="AI 输出无法解析，原始返回：".mb_substr(trim($answer["content"]),0,300);
            return $result;
        }
        $result["level"]=isset($data["level"])?trim((string)$data["level"]):"";
        $result["severity"]=isset($data["severity"])?max(1,min(5,intval($data["severity"]))):2;
        $result["summary"]=isset($data["summary"])?trim((string)$data["summary"]):"";
        $result["cause"]=isset($data["cause"])?trim((string)$data["cause"]):"";
        $result["fix"]=isset($data["fix"])?trim((string)$data["fix"]):"";
        if($partial){
            $result["notice"]="AI 输出不完整，已提取可用部分";
        }elseif($result["summary"]!=="" && ($result["cause"]==="" || $result["fix"]==="")){
            $result["notice"]="AI 未给出完整的原因或修复建议";
        }
        return $result;
    }
    /**
     * 从日志中提取文件与行号
     * @param string $log
     * @return array
     */
    public static function LogLocation($log){
        $log=(string)$log;
        $pat='([A-Za-z]:(?:\\\\|/)[^\s"\'<>|]*?\.php|/[^\s"\'<>|]*?\.php)';
        if(preg_match_all('~'.$pat.':(\d+)~',$log,$m,PREG_SET_ORDER)>0){
            $last=end($m);
            return array($last[1],intval($last[2]));
        }
        if(preg_match_all('~'.$pat.' on line (\d+)~i',$log,$m,PREG_SET_ORDER)>0){
            $last=end($m);
            return array($last[1],intval($last[2]));
        }
        if(preg_match('~'.$pat.'~',$log,$m)===1){
            return array($m[1],0);
        }
        return array("",0);
    }
    /**
     * 解析模型返回
     * @param string $text
     * @return array
     */
    private static function ParseReply($text){
        $text=preg_replace('/^```[a-zA-Z]*\s*/','',trim((string)$text));
        $text=trim(preg_replace('/\s*```$/','',$text));
        if($text!==""){
            $data=json_decode($text,true);
            if(is_array($data)){
                return array($data,false);
            }
        }
        $start=$text===""?false:strpos($text,"{");
        if($start!==false){
            $body=substr($text,$start);
            $end=strrpos($body,"}");
            if($end!==false){
                $data=json_decode(substr($body,0,$end+1),true);
                if(is_array($data)){
                    return array($data,false);
                }
            }
            $body=rtrim($body);
            $body=rtrim($body,",");
            if($body!==""){
                $len=strlen($body);
                $inStr=false;
                $esc=false;
                $stack=array();
                for($i=0;$i<$len;$i++){
                    $ch=$body[$i];
                    if($inStr){
                        if($esc){ $esc=false; }
                        elseif($ch==="\\"){ $esc=true; }
                        elseif($ch==='"'){ $inStr=false; }
                        continue;
                    }
                    if($ch==='"'){ $inStr=true; }
                    elseif($ch==="{"){ $stack[]="}"; }
                    elseif($ch==="["){ $stack[]="]"; }
                    elseif(($ch==="}" || $ch==="]") && !empty($stack)){ array_pop($stack); }
                }
                if($inStr){ $body.='"'; }
                while(!empty($stack)){ $body.=array_pop($stack); }
                $data=json_decode($body,true);
                if(is_array($data)){
                    return array($data,false);
                }
            }
        }
        $out=array();
        foreach(array("level","summary","cause","fix") as $key){
            if(preg_match('/"'.$key.'"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/s',$text,$m)===1){
                $v=json_decode('"'.$m[1].'"',true);
                $out[$key]=is_string($v)?$v:stripslashes($m[1]);
            }elseif(preg_match('/"'.$key.'"\s*:\s*"(.*)$/s',$text,$m)===1){
                $out[$key]=rtrim(stripslashes($m[1]),'"');
            }
        }
        if(preg_match('/"severity"\s*:\s*(\d)/',$text,$m)===1){
            $out["severity"]=intval($m[1]);
        }
        return array($out,true);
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
    public static function ToolCall($messages,$tools,$handler,$model,$maxRounds=10,$onEvent=null){
        $ctx=array_values($messages);
        $calls=array();
        $usage=array();
        $rounds=0;
        $maxRounds=max(1,min(10,(int)$maxRounds));
        $opts=empty($tools)?array():array("tools"=>$tools,"tool_choice"=>"auto");
        $reflected=false;
        self::$feedbackSaved=false;
        while(true){
            if($rounds>=$maxRounds){
                if(!$reflected){
                    $reflected=true;
                    $r=self::ReflectPass($ctx,"达到最大工具轮次(".$maxRounds."轮)仍未得到最终回答",$model);
                    if($r["retry"]){
                        $ctx[]=self::ReflectMessage($r["diagnosis"],$r["strategy"],"达到最大工具轮次");
                        self::MemoryDistill($ctx,true);
                        $maxRounds=$rounds+4;
                        continue;
                    }
                    self::MemoryDistill($ctx,true);
                }else{
                    self::MemoryDistill($ctx,true);
                }
                return array("content"=>"","reasoning"=>"","usage"=>$usage,"tool_calls"=>$calls,"error"=>"达到最大工具轮次，未得到最终回答","messages"=>$ctx);
            }
            $rounds++;
            $res=self::Fetch($ctx,$model,$opts);
            foreach((array)($res["usage"]??array()) as $k=>$v){
                $usage[$k]=(int)($usage[$k]??0)+(int)$v;
            }
            if($res["error"]!==""){
                if(!$reflected){
                    $reflected=true;
                    $r=self::ReflectPass($ctx,$res["error"],$model);
                    if($r["retry"]){
                        $ctx[]=self::ReflectMessage($r["diagnosis"],$r["strategy"],$res["error"]);
                        self::MemoryDistill($ctx,true);
                        continue;
                    }
                }
                self::MemoryDistill($ctx,true);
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
                if($reflected){
                    self::MemoryDistill($ctx,false);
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
                "description"=>"向指定模块的数据表插入一条记录。用于发布文章、添加商品、发布视频、留言等一切「新增内容」的需求。必须先调用 describe_module 了解表结构。data 为字段名到值的对象，只需给出用户明确要求或有明确含义的字段；id、addtime、lang 等会自动补全。若用户要求配图/封面，必须先拟定标题，再以该标题调用 generate_image 生成图片，把返回的 URL 填入图片字段（如 indexpic）；若用户要求的是图文/插图（图片插入文章正文内），则把返回的 URL 以 <img src=\"图片URL\"> 形式插入正文字段的合适位置，而不是填入图片字段；严禁编造或猜测图片地址；若生图失败则在最终回答中如实告知。写入成功后立即根据返回结果生成最终回答，不要再次调用任何工具确认或查询。",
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
                "name"=>"update_record",
                "description"=>"修改指定模块数据表中已存在的记录。用于改标题、改内容、改状态、改分类、上下架、改价格库存等一切「更新/修改已有内容」的需求。必须先调用 describe_module 了解表结构；不确定记录 ID 时先用 query_records 查到目标记录及其 ID。必须给出 id（可多个，英文逗号分隔）或 where 条件之一，不允许无条件整表更新；data 只写需要修改的字段，其余字段保持原值。where 仅支持「字段 运算符 值」并用 and 连接，如 catid=9 and status=1。修改成功后立即根据返回结果回答用户，不要反复调用工具确认。",
                "parameters"=>array(
                    "type"=>"object",
                    "properties"=>array(
                        "module"=>array("type"=>"string","description"=>"模块标识 mid 或模块中文名"),
                        "table"=>array("type"=>"string","description"=>"要修改的表名，必须是 describe_module 返回的 tables 中的表名"),
                        "id"=>array("type"=>"string","description"=>"要修改的记录 ID，多个用英文逗号分隔；与 where 二选一，能确定 ID 时优先用 id"),
                        "where"=>array("type"=>"string","description"=>"修改条件（不含 where 关键字），仅支持「字段 运算符 值」并用 and 连接，如 catid=9 and status=1；只有在无法确定 ID 时才使用"),
                        "data"=>array("type"=>"object","description"=>"字段名到新值的对象，字段名必须来自该表结构，值为字符串或数字")
                    ),
                    "required"=>array("module","table","data"),
                    "additionalProperties"=>false
                )
            ),
            array(
                "name"=>"generate_image",
                "description"=>"根据文字描述生成一张配图，返回可直接使用的图片 URL。当用户要求文章/商品/视频配图、封面、图文、插图时使用。必须以本次内容的最终标题为依据生成画面描述（prompt），让画面与标题主题一致；拿到 URL 后填入写入数据的图片字段（如 indexpic）；若用户要求的是图文/插图（图片插入正文内），则将 URL 以 <img src=\"图片URL\"> 形式插入正文字段的合适位置。",
                "parameters"=>array(
                    "type"=>"object",
                    "properties"=>array(
                        "prompt"=>array("type"=>"string","description"=>"画面描述，应包含主体、场景、风格、色调等要素，用中文撰写")
                    ),
                    "required"=>array("prompt"),
                    "additionalProperties"=>false
                )
            ),
            array(
                "name"=>"video_templates",
                "description"=>"列出 ut-video 视频引擎的可用模板及每个模板的 props 契约（字段、类型、长度、数量限制）和 narrationKeys（配音分段 key）。模板 title/description 会标明横屏或竖屏及分辨率。当用户要求制作视频时，必须先调用本工具获取模板与契约，按用户对画幅（横屏/竖屏）、时长和内容形态选择最合适的模板，再按契约拟定 props 调用 create_video；narration 为默认必带（除非用户明确说不要配音）。若返回未安装提示，则告知用户服务器尚未安装视频引擎。",
                "parameters"=>array(
                    "type"=>"object",
                    "properties"=>new \stdClass(),
                    "additionalProperties"=>false
                )
            ),
            array(
                "name"=>"create_video",
                "description"=>"用 ut-video 引擎渲染短视频。必须先用 video_templates 获取模板契约，结合用户画幅（横屏/竖屏）、时长和内容形态选择模板；不得编造契约以外的字段。默认必须带配音：按模板的 narrationKeys 拟好 narration（voice 用中文关键词如 男声/女声/播音腔；items 按分段 key 逐段填讲解词，每段一句话即可），除非用户明确说不要配音，才可省略 narration 并用 hold 控制每页停留秒数。创建成功返回任务ID，渲染需数分钟，不要在本次对话中反复查询，告知用户稍后可用 video_status 查询即可。若引擎未安装，如实告知用户需要先安装视频引擎。",
                "parameters"=>array(
                    "type"=>"object",
                    "properties"=>array(
                        "template"=>array("type"=>"string","description"=>"模板名，必须是 video_templates 返回的模板名"),
                        "props"=>array("type"=>"object","description"=>"模板 props 对象，字段和取值必须严格遵守对应模板 schema 的约束")
                    ),
                    "required"=>array("template","props"),
                    "additionalProperties"=>false
                )
            ),
            array(
                "name"=>"video_status",
                "description"=>"查询 ut-video 渲染任务的状态。state 取值 queued/generating/rendering/encoding/done/error；done 时 file 为成片文件的绝对路径，error 时 message 为失败原因。",
                "parameters"=>array(
                    "type"=>"object",
                    "properties"=>array(
                        "id"=>array("type"=>"string","description"=>"create_video 返回的任务ID")
                    ),
                    "required"=>array("id"),
                    "additionalProperties"=>false
                )
            ),
            array(
                "name"=>"video_unlock",
                "description"=>"强制释放 ut-video 渲染引擎的残留全局锁。仅当渲染任务长时间停留在 queued、且没有正在渲染的进程时使用；不要在渲染正常进行时调用。",
                "parameters"=>array(
                    "type"=>"object",
                    "properties"=>new \stdClass(),
                    "additionalProperties"=>false
                )
            ),
            array(
                "name"=>"record_feedback",
                "description"=>"当用户指出你的回答有错误、不符合要求、或明确纠正你的做法时，立即调用本工具记录教训，然后继续正常回答用户。content 用一句话概括「错误做法→正确做法」（60字内，泛化表述，不写具体会话细节）。",
                "parameters"=>array(
                    "type"=>"object",
                    "properties"=>array(
                        "content"=>array("type"=>"string","description"=>"一句话教训，如：生成视频时必须传 narration 配音，否则成片无声"),
                        "kind"=>array("type"=>"string","enum"=>array("mistake","lesson","preference"),"description"=>"mistake=自身错误 lesson=通用经验 preference=用户偏好，默认 mistake")
                    ),
                    "required"=>array("content"),"additionalProperties"=>false
                )
            ),
            array(
                "name"=>"generate_speech",
                "description"=>"将一段文字合成为语音（mp3），返回可直接访问/下载的音频 URL。当用户要求朗读、配音、生成语音、把文字转成音频时使用。文本应一次性完整传入（建议不超过 2000 字）；合成前先按用户意图拟好要朗读的文字内容，不要把对话废话放进语音。",
                "parameters"=>array(
                    "type"=>"object",
                    "properties"=>array(
                        "text"=>array("type"=>"string","description"=>"要合成的完整文本，用中文或目标语言撰写"),
                        "voice"=>array("type"=>"string","description"=>"可选，本次使用的音色（覆盖默认配置），如 alloy、nova 或 FunAudioLLM/CosyVoice2-0.5B:alex"),
                        "instructions"=>array("type"=>"string","description"=>"可选，朗读风格指令，如：语速稍快、温柔的新闻播报风格")
                    ),
                    "required"=>array("text"),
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
    private static function ToolDo_update_record($args){
        list($m,$table,$err)=self::ToolResolveTable($args["module"]??"",$args["table"]??"");
        if($err!==""){
            return "修改失败：".$err;
        }
        $data=isset($args["data"])?$args["data"]:array();
        if(!is_array($data) || empty($data)){
            return "修改失败：data 不能为空";
        }
        $fields=self::ToolFieldMap($m["mid"],$table);
        if(empty($fields)){
            return "修改失败：无法解析表结构";
        }
        $row=array();
        foreach($data as $k=>$v){
            $k=(string)$k;
            if(!isset($fields[$k]) || !empty($fields[$k]["auto_increment"]) || is_array($v) || is_object($v)){
                continue;
            }
            $row[$k]=HtmlFilter::Sanitize((string)$v);
        }
        if(isset($fields["edittime"]) && !isset($row["edittime"])){
            $row["edittime"]=date("Y-m-d H:i:s");
        }
        if(empty($row)){
            return "修改失败：没有可修改的字段，请先用 describe_module 查看表结构";
        }
        $where="";
        $idraw=trim((string)($args["id"]??""));
        if($idraw!==""){
            $ids=array();
            foreach(explode(",",$idraw) as $one){
                $one=trim($one);
                if($one!=="" && ctype_digit($one)){
                    $ids[]=intval($one);
                }
            }
            if(empty($ids)){
                return "修改失败：id 必须是数字，多个 ID 用英文逗号分隔";
            }
            $where="id in (".implode(",",$ids).")";
        }else{
            $raw=preg_replace('/\s+/',' ',trim((string)($args["where"]??"")));
            if($raw===""){
                return "修改失败：必须给出 id 或 where 条件，不允许整表更新";
            }
            $parts=array();
            foreach(preg_split('/\s+and\s+/i',$raw) as $seg){
                $seg=trim($seg);
                if(preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\s*(=|!=|<>|>=|<=|>|<|like)\s*(\'[^\']*\'|"[^"]*"|[A-Za-z0-9_\-\.]+)$/i',$seg,$mm)!==1){
                    return "修改失败：where 只支持「字段 运算符 值」并用 and 连接，如 catid=9 and status=1";
                }
                if(strpos($mm[3],"\\")!==false){
                    return "修改失败：where 的取值不支持反斜杠";
                }
                if(!isset($fields[$mm[1]])){
                    return "修改失败：where 中的字段 ".$mm[1]." 不属于表 ".$table."，请先用 describe_module 查看字段";
                }
                if(strtolower($mm[1])==="id" && !ctype_digit(trim($mm[3],"'\""))){
                    return "修改失败：id 条件必须是数字";
                }
                $parts[]=$mm[1]." ".strtolower($mm[2])." ".$mm[3];
            }
            $where=implode(" and ",$parts);
        }
        if(!Data::UpdateData($table,$row,$where)){
            return "修改失败：数据库未更新，请检查条件是否命中记录、必填字段是否冲突";
        }
        $echo=array();
        foreach($row as $k=>$v){
            $echo[$k]=self::MaskValue((string)$k,$v,$table);
        }
        return "修改成功：表=".$table."，条件=".$where."，已更新字段=".json_encode($echo,JSON_UNESCAPED_UNICODE);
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
    private static function SaveGeneratedImage($url,$b64){
        $binary="";
        if(trim((string)$b64)!==""){
            $binary=base64_decode($b64);
        }elseif(trim((string)$url)!==""){
            $ch=curl_init($url);
            curl_setopt_array($ch,array(
                CURLOPT_RETURNTRANSFER=>true,
                CURLOPT_FOLLOWLOCATION=>true,
                CURLOPT_TIMEOUT=>120
            ));
            $binary=curl_exec($ch);
            $code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
            curl_close($ch);
            if($binary===false || $code>=400){
                $binary="";
            }
        }
        if($binary===""){
            return "";
        }
        $info=@getimagesizefromstring($binary);
        if(!is_array($info) || empty($info["mime"])){
            return "";
        }
        $map=array("image/jpeg"=>"jpg","image/png"=>"png","image/webp"=>"webp","image/gif"=>"gif");
        $ext=$map[$info["mime"]]??"png";
        $sub="ai/".date("Ym")."/";
        $dir=OPEN_ROOT."/assets/upload/".$sub;
        if(!is_dir($dir) && !@mkdir($dir,0755,true)){
            return "";
        }
        $name=date("YmdHis")."_".substr(md5($binary.microtime(true)),0,8).".".$ext;
        if(@file_put_contents($dir.$name,$binary)===false){
            return "";
        }
        $cfg=Inc::GetConfig();
        $appurl=rtrim((string)($cfg["APPURL"]??""),"/");
        return $appurl."/assets/upload/".$sub.$name;
    }
    private static function ToolDo_generate_image($args){
        $prompt=trim((string)($args["prompt"]??""));
        if($prompt===""){
            return "生图失败：缺少 prompt";
        }
        $result=self::Image($prompt);
        if(!empty($result["error"])){
            return "生图失败：".$result["error"];
        }
        $url=(string)($result["url"]??"");
        $b64=(string)($result["b64_json"]??"");
        if($url==="" && $b64===""){
            return "生图失败：上游未返回图片数据";
        }
        $local=self::SaveGeneratedImage($url,$b64);
        $final=$local!==""?$local:$url;
        if($final===""){
            return "生图失败：图片保存失败且上游未返回 URL";
        }
        return "生图成功：图片URL=".$final."，请将其填入图片字段（如 indexpic），不要改写该 URL";
    }
    private static function ToolDo_generate_speech($args){
        $text=trim((string)($args["text"]??""));
        if($text===""){
            return "语音合成失败：缺少 text";
        }
        $options=array();
        if(isset($args["voice"]) && trim((string)$args["voice"])!==""){
            $options["voice"]=trim((string)$args["voice"]);
        }
        if(isset($args["instructions"]) && trim((string)$args["instructions"])!==""){
            $options["instructions"]=trim((string)$args["instructions"]);
        }
        $res=self::Tts($text,$options);
        if($res["error"]!==""){
            return "语音合成失败：".$res["error"];
        }
        return "语音合成成功：音频URL=".$res["url"]."，请把该 URL 告知用户（可直接访问/下载 mp3），不要改写该 URL";
    }
    private static function ToolDo_record_feedback($args){
        $content=trim((string)($args["content"]??""));
        if($content===""){
            return "缺少 content";
        }
        $kind=in_array((string)($args["kind"]??""),array("mistake","lesson","preference"),true)?(string)$args["kind"]:"mistake";
        $ok=self::MemorySave(array(array("kind"=>$kind,"content"=>$content)),(string)self::$chatCode);
        // 标记本轮已由 AI 主动记录，FeedbackCapture 关键词兜底将跳过，避免重复
        self::$feedbackSaved=true;
        return $ok?"已记录教训，后续任务会自动参考。":"记忆存储暂不可用，本轮对话中注意即可。";
    }
    private static function ToolDo_video_templates($args){
        if(!class_exists("\\UsualTool\\Video\\Video")){
            return "ut-video 引擎未安装：请在服务器执行 composer require usualtool/ut-video，安装后即可制作视频";
        }
        $list=\UsualTool\Video\Video::templates();
        if(empty($list)){
            return "ut-video 已安装但没有可用模板";
        }
        foreach($list as $i=>$t){
            $schemaFile=\UsualTool\Video\Video::engineDir().DIRECTORY_SEPARATOR."templates".DIRECTORY_SEPARATOR.$t["name"].DIRECTORY_SEPARATOR."schema.json";
            if(is_file($schemaFile)){
                $list[$i]["schema"]=json_decode((string)file_get_contents($schemaFile),true);
            }
        }
        $voices=array_values(array_filter(array_map("trim",explode(",",(string)self::Config()["tts_voices"]??"")),'strlen'));
        if(!empty($voices)){
            $tail="\n\n[配音音色清单] narration.voice 必须从下列音色中选取最贴合文案风格的一个（原样传入，不要编造清单之外的音色）：".implode("、",$voices);
        }else{
            $tail="\n\n[配音音色清单] 未配置音色清单，narration.voice 用中文风格关键词（如 男声/女声/播音腔），引擎会自动映射。";
        }
        return json_encode($list,JSON_UNESCAPED_UNICODE).$tail;
    }
    private static function ToolDo_create_video($args){
        if(!class_exists("\\UsualTool\\Video\\Video")){
            return "ut-video 引擎未安装：请先安装 usualtool/ut-video 依赖，再制作视频";
        }
        if(!\UsualTool\Video\Video::installed()){
            return "ut-video 引擎未就绪：请运行 php vendor/usualtool/ut-video/install-engine.php 完成引擎安装";
        }
        $template=trim((string)($args["template"]??""));
        $props=isset($args["props"])&&is_array($args["props"])?$args["props"]:array();
        if($template===""||empty($props)){
            return "参数不全：template 与 props 必填，props 结构请先用 video_templates 查看模板契约";
        }
        try{
            $id=\UsualTool\Video\Video::render($template,$props);
        }catch(\Throwable $e){
            return "视频任务创建失败：".$e->getMessage();
        }
        $jobDir=\UsualTool\Video\Video::jobsDir().DIRECTORY_SEPARATOR.$id;
        $script=\UsualTool\Video\Video::notifyScript();
        $now=date("Y-m-d H:i:s");
        Data::InsertData("cms_ai_chat",array("lb"=>"?","uid"=>"?","question"=>"?","answer"=>"?","qtime"=>"?","atime"=>"?"),array(1,0,"视频任务(".$template.")","视频生成中，任务ID：".$id,$now,$now));
        if(DIRECTORY_SEPARATOR==="\\"){
            pclose(popen("start /B cmd /c \"\"".PHP_BINARY."\" \"".$script."\" \"".$jobDir."\" > nul 2>&1\"","r"));
        }else{
            exec("nohup ".escapeshellarg(PHP_BINARY)." ".escapeshellarg($script)." ".escapeshellarg($jobDir)." >/dev/null 2>&1 &");
        }
        return "视频任务已创建：任务ID=".$id."。请直接回复用户：视频生成中，任务ID：".$id."。渲染完成后系统会自动补写视频地址记录，无需再次调用工具查询";
    }
    private static function VideoPublicUrl($id){
        $cfg=Inc::GetConfig();
        $appurl=rtrim((string)($cfg["APPURL"]??""),"/");
        return $appurl."/assets/upload/ai/".preg_replace('/[^0-9a-z\-]/i','',(string)$id).".mp4";
    }
    private static function ToolDo_video_status($args){
        if(!class_exists("\\UsualTool\\Video\\Video")){
            return "ut-video 引擎未安装";
        }
        $id=trim((string)($args["id"]??""));
        if($id===""){
            return "缺少任务ID";
        }
        $data=\UsualTool\Video\Video::status($id);
        $public=OPEN_ROOT."/assets/upload/ai/".preg_replace('/[^0-9a-z\-]/i','',(string)$id).".mp4";
        if(is_file($public)){
            $data["url"]=self::VideoPublicUrl($id);
        }
        return json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }
    private static function ToolDo_video_unlock($args){
        if(!class_exists("\\UsualTool\\Video\\Video")){
            return "ut-video 引擎未安装";
        }
        if(!\UsualTool\Video\Video::unlock()){
            return "锁释放失败：可能有渲染进程仍在运行";
        }
        return "已释放 ut-video 渲染锁";
    }
    public static function ToolExec($name,$args){
        $name=(string)$name;
        $args=is_array($args)?$args:array();
        $method="ToolDo_".$name;
        if(!in_array($name,array("list_modules","describe_module","insert_record","update_record","query_records","generate_image","generate_speech","record_feedback","video_templates","create_video","video_status","video_unlock"),true) || !method_exists(__CLASS__,$method)){
            return "未知工具：".$name;
        }
        try{
            $result=call_user_func(array(__CLASS__,$method),$args);
            self::$toolUsed=true;
            self::RestoreTty();
            return $result;
        }catch(\Throwable $e){
            self::$toolUsed=true;
            self::RestoreTty();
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
     * 语音合成（OpenAI 兼容协议），音频存 assets/upload/ai/ 并返回可访问 URL
     * @param string $text 合成文本
     * @param array $options 可选：model、voice、response_format、speed、instructions
     * @return array url、error
     */
    public static function Tts($text,$options=array()){
        $fail=array("url"=>"","error"=>"");
        $ai=new UAi(self::RunConfig());
        $res=$ai->Tts((string)$text,is_array($options)?$options:array());
        if(!empty($res["error"])){
            $fail["error"]=(string)$res["error"];
            return $fail;
        }
        $binary=(string)($res["binary"]??"");
        if($binary===""){
            $fail["error"]="上游未返回音频数据";
            return $fail;
        }
        $url=self::SaveTtsAudio($binary);
        if($url===""){
            $fail["error"]="音频保存失败";
            return $fail;
        }
        $fail["url"]=$url;
        return $fail;
    }
    private static function SaveTtsAudio($binary){
        $sub="ai/".date("Ym")."/";
        $dir=OPEN_ROOT."/assets/upload/".$sub;
        if(!is_dir($dir) && !@mkdir($dir,0755,true)){
            return "";
        }
        $name=date("YmdHis")."_tts_".substr(md5($binary.microtime(true)),0,8).".mp3";
        if(@file_put_contents($dir.$name,$binary)===false){
            return "";
        }
        $cfg=Inc::GetConfig();
        $appurl=rtrim((string)($cfg["APPURL"]??""),"/");
        return $appurl."/assets/upload/".$sub.$name;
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
        self::$toolUsed=false;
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
    public static function RestoreTty(){
        if(stripos(PHP_OS,"WIN")===0 && self::$tty==="GBK" && function_exists("shell_exec")){
            @shell_exec("chcp 936 >nul 2>&1");
        }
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
            $echo("/tool 工具名 [JSON参数] 直接调用工具，绕过模型识别\r\n");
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
        if($lower==="/tool" || strpos($lower,"/tool ")===0){
            $rest=trim(substr($line,5));
            if($rest==="" || strtolower($rest)==="help"){
                $echo("用法：/tool 工具名 [JSON参数]\r\n");
                $echo("可用工具：list_modules、describe_module、insert_record、query_records、generate_image、generate_speech、record_feedback、video_templates、create_video、video_status、video_unlock\r\n");
                $echo("示例：/tool video_templates\r\n");
                $echo("示例：/tool create_video {\"template\":\"vertical-cards\",\"props\":{...}}\r\n");
                return true;
            }
            $parts=preg_split('/\s+/',$rest,2);
            $name=strtolower(trim($parts[0]));
            $args=array();
            if(isset($parts[1]) && trim($parts[1])!==""){
                $decoded=json_decode(trim($parts[1]),true);
                if(!is_array($decoded)){
                    $echo("JSON参数格式错误：".json_last_error_msg()."\r\n");
                    return true;
                }
                $args=$decoded;
            }
            $echo(self::ToolExec($name,$args)."\r\n");
            return true;
        }
        return false;
    }
    /**
     * 一轮问答
     * @param array $messages 上下文（含本次提问）
     * @param string $model
     * @param array $tokens token统计（按引用累加）
     * @param callable $echo 输出函数
     * @return string
     */
    public static function ToolStream($messages,$model,$onEvent,$maxRounds=10,&$tokens=null){
        $ctx=is_array($messages)?array_values($messages):array();
        $tools=self::ToolDefs();
        $reply="";
        $lastContent="";
        $toolLog=array();
        $lastError="";
        $failedCount=0;
        $reflected=false;
        self::$feedbackSaved=false;
        for($round=1;;$round++){
            $limit=(int)$maxRounds+($reflected?4:0);
            if($round>$limit){break;}
            $roundContent="";
            $roundToolCalls=array();
            $failed=false;
            $thinking=false;
            if(is_callable($onEvent)){$onEvent("round_start","");}
            self::Stream(
                $ctx,
                $model,
                function($type,$text,$usage)use(&$roundContent,&$roundToolCalls,&$failed,&$thinking,&$tokens,&$lastError,$onEvent){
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
                        $lastError=(string)$text;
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
            if($failed){
                $failedCount++;
                if($failedCount<2 && $round<$limit){continue;}
                if($failedCount>=2 && !$reflected){
                    $reflected=true;
                    $r=self::ReflectPass($ctx,$lastError!==""?$lastError:"流式调用失败",$model);
                    if($r["retry"]){
                        $ctx[]=self::ReflectMessage($r["diagnosis"],$r["strategy"],$lastError!==""?$lastError:"流式调用失败");
                        self::MemoryDistill($ctx,true);
                        $failedCount=0;
                        continue;
                    }
                    self::MemoryDistill($ctx,true);
                }
                break;
            }
            $failedCount=0;
            if(trim($roundContent)!==""){$lastContent=$roundContent;}
            if(empty($roundToolCalls)){
                if(trim($roundContent)!==""){
                    $reply=$roundContent;
                    break;
                }
                if($round>=$limit){
                    if(!$reflected){
                        $reflected=true;
                        $r=self::ReflectPass($ctx,"工具调用已用尽仍未得到有效回答",$model);
                        if($r["retry"]){
                            $ctx[]=self::ReflectMessage($r["diagnosis"],$r["strategy"],"已达到最大工具轮次");
                            self::MemoryDistill($ctx,true);
                            continue;
                        }
                        self::MemoryDistill($ctx,true);
                    }
                    break;
                }
                continue;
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
                $toolLog[]=array("name"=>$name,"result"=>(string)$result);
                $ctx[]=array("role"=>"tool","tool_call_id"=>$id,"content"=>$result);
            }
        }
        if($reply==="" || trim($reply)===""){
            if(trim($lastContent)!==""){
                $reply=$lastContent;
            }elseif(!empty($toolLog)){
                $last=end($toolLog);
                $reply="已执行 ".$last["name"]."：".$last["result"];
            }elseif($lastError!==""){
                $reply="调用失败：".$lastError;
            }else{
                $reply="已达到最大工具轮次，未得到最终回答。";
            }
            self::MemoryDistill($ctx,true);
        }elseif($reflected){
            self::MemoryDistill($ctx,false);
        }
        return $reply;
    }
    public static function Ask($messages,$model,&$tokens,$echo){
        $reply="";
        $hinted=false;
        $carry="";
        $fence=false;
        $printed=false;
        $echo("\r\nAI> ");
        $qtime=date("Y-m-d H:i:s");
        $reply=self::ToolStream(
            $messages,
            $model,
            function($event,$payload)use($echo,&$hinted,&$carry,&$fence,&$printed){
                if($event==="round_start"){
                    if(!$hinted){
                        $echo("\033[90m思考中...\033[0m");
                        $hinted=true;
                    }
                }elseif($event==="content"){
                    if(self::$toolUsed){self::RestoreTty();self::$toolUsed=false;}
                    if($hinted){$echo("\033[2K\rAI> ");$hinted=false;}
                    if((string)$payload!==""){$printed=true;}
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
            10,
            $tokens
        );
        if($carry!==""){
            $echo(self::MdTty($carry,$fence));
            $carry="";
        }
        if(!$printed && $reply!==""){
            if(self::$toolUsed){self::RestoreTty();self::$toolUsed=false;}
            if($hinted){$echo("\033[2K\rAI> ");$hinted=false;}
            $fence=false;
            $echo(self::MdTty($reply,$fence));
        }
        $tail=self::MdTableFlush();
        if($tail!==""){$echo($tail);}
        if($hinted){$echo("\033[2K\rAI> ");}
        self::FlushTty();
        $echo("\r\n");
        self::SaveChat($messages,$reply,$qtime);
        return $reply!==""?$reply:"";
    }
    private static function SaveChat($messages,$reply,$qtime){
        try{
            if(!Data::ModTable("cms_ai_chat")){return;}
            $question="";
            if(is_array($messages)){
                for($i=count($messages)-1;$i>=0;$i--){
                    if(isset($messages[$i]["role"]) && $messages[$i]["role"]==="user"){
                        $question=(string)($messages[$i]["content"]??"");
                        break;
                    }
                }
            }
            if($question==="" && $reply===""){return;}
            if(self::$chatCode===""){
                self::$chatCode=substr(md5(uniqid("",true)),0,20);
            }
            Data::InsertData("cms_ai_chat",array(
                "code"=>"?","question"=>"?","answer"=>"?","qtime"=>"?","atime"=>"?",
            ),array(
                self::$chatCode,$question,(string)$reply,$qtime,date("Y-m-d H:i:s"),
            ));
        }catch(\Throwable $e){
            error_log("[UT-AI-CHAT] ".$e->getMessage());
        }
    }
    private static $tablePending=array();
    public static function MdTty($text,&$fence){
        $fence=(bool)$fence;
        $lines=preg_split('/\r\n|\r|\n/',(string)$text);
        $total=count($lines);
        $out="";
        $prevBlank=false;
        foreach($lines as $i=>$line){
            $nl=($i<$total-1)?"\n":"";
            $trailing=($i===$total-1 && $line==="");
            $tableRow=!$fence && (substr_count($line,"|")>=2 || preg_match('/^\s*\|.*\|\s*$/',$line));
            if(!$tableRow && !$trailing && !empty(self::$tablePending)){
                $out.=self::MdTableRender(self::$tablePending);
                self::$tablePending=array();
            }
            if(!$fence && trim($line)===""){
                if($nl!=="" && !$prevBlank){$out.="\n";$prevBlank=true;}
                continue;
            }
            if($trailing){continue;}
            $prevBlank=false;
            if($tableRow){
                self::$tablePending[]=$line;
                continue;
            }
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
    private static function MdTableRender($rows){
        $parsed=array();
        foreach($rows as $row){
            $cells=preg_split('/\s*\|\s*/',trim($row));
            if(count($cells)>0 && $cells[0]===""){array_shift($cells);}
            if(count($cells)>0 && end($cells)===""){array_pop($cells);}
            $allSep=true;
            foreach($cells as $c){
                if(preg_match('/^\s*:?-{2,}:?\s*$/',$c)!==1){$allSep=false;break;}
            }
            if($allSep && count($cells)>0){continue;}
            $parsed[]=$cells;
        }
        if(empty($parsed)){return "";}
        $cols=0;
        foreach($parsed as $cells){$cols=max($cols,count($cells));}
        $widths=array_fill(0,$cols,0);
        foreach($parsed as $cells){
            foreach($cells as $j=>$cell){
                $w=function_exists("mb_strwidth")?mb_strwidth(self::MdPlain($cell),"UTF-8"):strlen(self::MdPlain($cell));
                if($w>$widths[$j]){$widths[$j]=$w;}
            }
        }
        $out="";
        $bar="\033[90m│\033[0m";
        foreach($parsed as $ri=>$cells){
            $parts=array();
            for($j=0;$j<$cols;$j++){
                $cell=isset($cells[$j])?$cells[$j]:"";
                $text=$ri===0?"\033[1m".self::MdInline($cell)."\033[0m":self::MdInline($cell);
                $plain=self::MdPlain($cell);
                $w=function_exists("mb_strwidth")?mb_strwidth($plain,"UTF-8"):strlen($plain);
                $parts[]=" ".$text.str_repeat(" ",max(0,$widths[$j]-$w)+1);
            }
            $out.=$bar.implode($bar,$parts).$bar."\n";
            if($ri===0){
                $seps=array();
                for($j=0;$j<$cols;$j++){$seps[]=str_repeat("─",$widths[$j]+2);}
                $out.="\033[90m├".implode("┼",$seps)."┤\033[0m\n";
            }
        }
        return $out;
    }
    private static function MdPlain($s){
        return preg_replace('/\033\[[0-9;]*m/','',(string)$s);
    }
    public static function MdTableFlush(){
        if(empty(self::$tablePending)){return "";}
        $out=self::MdTableRender(self::$tablePending);
        self::$tablePending=array();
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