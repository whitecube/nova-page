<?php

namespace Whitecube\NovaPage\Sources;

use \App;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Whitecube\NovaPage\Pages\Template;

class Database implements SourceInterface {

    /**
     * The table used to store static pages content
     *
     * @var string
     */
    protected $table;

    /**
     * The model used to store static pages content
     *
     * @var string
     */
    protected $model;

    /**
     * The fetched model instance
     *
     * @var \Illuminate\Database\Eloquent\Model
     */
    protected $original;

    /**
     * Retrieve the source's name
     *
     * @return string
     */
    public function getName()
    {
        return 'database';
    }

    /**
     * Set the source's configuration parameters
     *
     * @return string
     */
    public function setConfig(array $config)
    {
        $this->table = $config['table_name'];
        $this->model = $config['model'];
    }

    /**
     * Retrieve data from the database
     *
     * @param \Whitecube\NovaPage\Pages\Template $template
     * @return object
     */
    public function fetch(Template $template)
    {
        $model = $this->getOriginal($template);

        if(!$model->id) {
            return;
        }

        $attributes = $this->getParsedAttributes(
            $template,
            $this->decodeAttributes($model->attributes)
        );

        return [
            'title' => $model->title,
            'created_at' => $model->created_at,
            'updated_at' => $model->updated_at,
            'attributes' => $attributes
        ];
    }

    /**
     * Save template in the database
     *
     * @param \Whitecube\NovaPage\Pages\Template $template
     * @return void
     */
    public function store(Template $template)
    {
        $original = $this->getOriginal($template);

        $original->fill([
            'name' => $template->getName(),
            'title' => $template->getTitle(),
            'type' => $template->getType(),
            'attributes' => $this->encodeAttributes($original, $template->getAttributes()),
            'created_at' => $template->getDate('created_at'),
            'updated_at' => Carbon::now()
        ]);

        $original->save();
    }

    /**
     * Decode the stored attributes, which are a JSON string unless
     * the model casts them (e.g. "array", "object" or "collection").
     *
     * @param mixed $value
     * @return array
     */
    protected function decodeAttributes($value)
    {
        if(!$value) {
            return [];
        }

        if(is_string($value)) {
            return json_decode($value, true) ?? [];
        }

        if(is_array($value)) {
            return $value;
        }

        return json_decode(json_encode($value), true) ?? [];
    }

    /**
     * Encode the attributes as JSON, unless the model's cast already does
     * it: encoding them twice would store a JSON string inside JSON.
     *
     * @param \Illuminate\Database\Eloquent\Model $model
     * @param array $attributes
     * @return array|string
     */
    protected function encodeAttributes($model, array $attributes)
    {
        if($model->hasCast('attributes', ['array', 'json', 'object', 'collection', 'encrypted:array', 'encrypted:json', 'encrypted:object', 'encrypted:collection'])) {
            return $attributes;
        }

        return json_encode($attributes);
    }

    /**
     * Retrieve original StaticPage model
     *
     * @param \Whitecube\NovaPage\Pages\Template $template
     * @return null|\Illuminate\Database\Eloquent\Model
     */
    public function getOriginal(Template $template)
    {
        if(!$this->original) {
            $instance = call_user_func($this->model . '::where', 'name', $template->getName())->first();

            $this->original = $instance ?? (new $this->model);
        }

        return $this->original;
    }

    /**
     * Retrieve and parse attributes array
     *
     * @param \Whitecube\NovaPage\Pages\Template $template
     * @param array $attributes
     * @return array
     */
    protected function getParsedAttributes(Template $template, $attributes)
    {
        foreach ($attributes as $key => $value) {
            if(!is_array($value) && !is_object($value)) continue;
            if($template->isJsonAttribute($key)) continue;
            $attributes[$key] = json_encode($value);
        }

        return $attributes;
    }

    /**
     * Get the text to display in the missing value exception
     *
     * @return string
     */
    public function getErrorLocation($type, $name)
    {
        return $this->getName() . ' table "' . $this->table . '". Page "' . $name . '".';
    }
}
