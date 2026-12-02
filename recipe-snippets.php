<?php
/**
 * @link              http://uwaterloo.ca
 * @since             1.0.0
 * @package           Recipe_Snippets
 *
 * @recipe-snippets
 * Plugin Name:       SEO Recipe Snippets
 * Plugin URI:        http://wordpress.org/plugins/recipe-snippets/
 * Description:       Add recipe snippets to Google search results for SEO.
 * Version:           1.1.0
 * Author:            Waterloo Plugins
 * Author URI:        https://uwaterloo.ca/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       recipe-snippets
 */
// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

class RecipeSnippets {
	private $props;
	private $showRecipe=false;

	private function time_to_iso8601_duration($time) {
	    $units = array(
	        "Y" => 365*24*3600,
	        "D" =>     24*3600,
	        "H" =>        3600,
	        "M" =>          60,
	        "S" =>           1,
	    );

	    $str = "P";
	    $istime = false;

	    foreach ($units as $unitName => &$unit) {
	        $quot  = intval($time / $unit);
	        $time -= $quot * $unit;
	        $unit  = $quot;
	        if ($unit > 0) {
	            if (!$istime && in_array($unitName, array("H", "M", "S"))) { // There may be a better way to do this
	                $str .= "T";
	                $istime = true;
	            }
	            $str .= strval($unit) . $unitName;
	        }
	    }

	    return $str;
	}

	private function stringToDuration($str) {
		$str=preg_replace('/\band\b/i','',$str);

		$time=strtotime($str,0);
		if($time===false||$time<=0)
			return null;

		return $this->time_to_iso8601_duration($time);
	}

	private function format_string($str) {
		$str=preg_replace('/<br\s*\/?>/i',"\n",$str);
		$str=trim($str);
		return $str;
	}

	// One HowToStep per line, without the leading "1." or "-".
	private function steps($content) {
		$steps=array();
		$text=preg_replace('/<(br|\/p|\/li)\b[^>]*>/i',"\n",$content);
		foreach(explode("\n",wp_strip_all_tags($text)) as $line){
			$line=trim(preg_replace('/^\s*(\d+[.)]|[-*])\s+/','',$line));
			if($line!=='')
				$steps[]=array('@type'=>'HowToStep','text'=>$line);
		}
		return $steps;
	}

	public function __construct() {
		$this->props=array(
			'@context'=> 'https://schema.org/',
			'@type'=> 'Recipe'
		);
	}

	public function setupPost() {
		if(!is_singular())
			return;

		global $post;
		$this->props['name']=$post->post_title;
		$this->props['datePublished']=date('Y-m-d',strtotime($post->post_date));
		$author=get_the_author_meta('display_name',$post->post_author);
		if($author)
			$this->props['author']=array('@type'=>'Person','name'=>$author);
		if(has_excerpt($post))
			$this->props['description']=wp_strip_all_tags($post->post_excerpt);
		if(has_post_thumbnail())
			$this->props['image']=wp_get_attachment_url(get_post_thumbnail_id($post->ID));
	}

	public function processShortcode($attrs, $content='') {
		if(!isset($attrs['type']))
			return '';

		$this->showRecipe=true;
		$content=trim((string)$content);

		$type=$attrs['type'];
		$props=&$this->props;
		if($type==='name')
			$props['name']=$content;
		if($type==='image')
			$props['image']=$content;
		if($type==='description')
			$props['description']=$this->format_string($content);
		if($type==='rating')
			$props['ratingValue']=$content;
		if($type==='ratingCount')
			$props['reviewCount']=$content;
		if($type==='prepTime' && ($duration=$this->stringToDuration($content)))
			$props['prepTime']=$duration;
		if($type==='cookTime' && ($duration=$this->stringToDuration($content)))
			$props['cookTime']=$duration;
		if($type==='totalTime' && ($duration=$this->stringToDuration($content)))
			$props['totalTime']=$duration;
		if($type==='datePublished' && ($date=strtotime($content))!==false)
			$props['datePublished']=gmdate('Y-m-d',$date);
		$simple=array('category'=>'recipeCategory','cuisine'=>'recipeCuisine','keywords'=>'keywords');
		if(isset($simple[$type]))
			$props[$simple[$type]]=wp_strip_all_tags($content);
		if($type==='calories')
			$props['nutrition']=array('@type'=>'NutritionInformation','calories'=>wp_strip_all_tags($content));
		if($type==='yield')
			$props['recipeYield']=$this->format_string($content);
		if($type==='instructions')
			$props['recipeInstructions']=$this->steps($content);
		if($type==='ingredient'){
			if(!isset($props['recipeIngredient']))
				$props['recipeIngredient']=[];
			// Shortcodes can run more than once per request (e.g. excerpts).
			if(!in_array($content,$props['recipeIngredient'],true))
				$props['recipeIngredient'][]=$content;
		}

		if(!isset($attrs['display'])||$attrs['display']!=='none')
			return $content;
		return '';
	}

	public function printData() {
		if(!$this->showRecipe || !is_singular())
			return;

		$props=$this->props;

		if(isset($props['ratingValue'])||isset($props['reviewCount'])){
			$t=array('@type'=>'AggregateRating');
			if(isset($props['ratingValue'])){
				$t['ratingValue']=$props['ratingValue'];
				unset($props['ratingValue']);
			}
			if(isset($props['reviewCount'])){
				$t['reviewCount']=$props['reviewCount'];
				unset($props['reviewCount']);
			}
			$props['aggregateRating']=(object)$t;
		}

		if(isset($props['name'])){
			?>
			<script type="application/ld+json">
			<?php echo wp_json_encode((object) $props, JSON_HEX_TAG | JSON_HEX_AMP); ?>
			</script>
			<?php
		}
	}

	function add_action_links($links) {
		$links[] = '<a href="https://wordpress.org/plugins/recipe-snippets/" target="_blank">Instructions</a>';
		return $links;
	}
}

$recipeSnippets = new RecipeSnippets();

add_shortcode('recipe', array(&$recipeSnippets, 'processShortcode'));
add_action('wp', array(&$recipeSnippets, 'setupPost'));
add_action('wp_footer', array(&$recipeSnippets, 'printData'));
add_filter('plugin_action_links_'.plugin_basename(__FILE__), array(&$recipeSnippets, 'add_action_links'));
